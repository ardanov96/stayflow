<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    addDays,
    clampGridPosition,
    computeResizedDeparture,
    computeVirtualRange,
    diffDays,
    projectBookingBar,
    statusPresentation,
} from '@/lib/tapeChart';

const props = defineProps({
    chart: {
        type: Object,
        default: null,
    },
});

const { t } = useI18n();

const currentChart = ref(props.chart);
const loading = ref(false);
const busyReservationId = ref(null);
const statusMessage = ref('');
const errorMessage = ref('');

// Filter & window controls
const selectedRoomTypeId = ref('all');
const windowDays = ref(
    props.chart?.dates?.length ? Math.min(60, Math.max(7, props.chart.dates.length)) : 14,
);
const windowPresets = [7, 14, 30, 60];

// Layout geometry (responsive for tablet vs desktop)
const ROW_HEIGHT = 48;
const STICKY_COL_WIDTH = 176;
const viewportWidth = ref(1024);
const viewportHeight = ref(560);
const scrollLeft = ref(0);
const scrollTop = ref(0);
const gridScrollport = ref(null);

const dayWidth = computed(() => (viewportWidth.value < 900 ? 72 : 96));

// Keyboard roving focus state
const activeRowIndex = ref(0);
const activeColIndex = ref(0);

// Drag-and-drop move state
const draggingBooking = ref(null);
const dropTargetRoomId = ref(null);

// Pointer drag-to-extend state
const resizingState = ref(null);

// Quick-create dialog state
const createDialog = ref(null);
const createSubmitting = ref(false);
const createForm = ref({
    room_type_id: '',
    room_unit_id: '',
    rate_plan_id: '',
    guest_id: '',
    arrival: '',
    departure: '',
    adults: 2,
    children: 0,
});

// Manage (Move / Extend / Unassign) dialog state
const manageDialog = ref(null);
const manageBooking = ref(null);
const manageSubmitting = ref(false);
const manageForm = ref({
    room_unit_id: '',
    arrival: '',
    departure: '',
});

const legendStatuses = ['confirmed', 'checked_in', 'pending_payment', 'checked_out', 'out_of_order'];

const dates = computed(() => currentChart.value?.dates ?? []);
const roomTypes = computed(() => currentChart.value?.room_types ?? []);
const ratePlans = computed(() => currentChart.value?.rate_plans ?? []);
const guestOptions = computed(() => currentChart.value?.guests ?? []);
const unassignedBookings = computed(() => currentChart.value?.unassigned ?? []);

const filteredRooms = computed(() => {
    const rooms = currentChart.value?.rooms ?? [];
    if (selectedRoomTypeId.value === 'all') {
        return rooms;
    }
    const targetId = Number(selectedRoomTypeId.value);
    return rooms.filter((r) => r.room_type_id === targetId);
});

const bookingsByRoomId = computed(() => {
    const map = new Map();
    for (const booking of currentChart.value?.bookings ?? []) {
        if (!booking.room_unit_id) continue;
        const list = map.get(booking.room_unit_id) ?? [];
        list.push(booking);
        map.set(booking.room_unit_id, list);
    }
    return map;
});

// 2D Virtualization windows: keeps DOM light even at 100 rooms × 60 days
const rowWindow = computed(() =>
    computeVirtualRange({
        scrollOffset: scrollTop.value,
        viewportSize: viewportHeight.value,
        itemSize: ROW_HEIGHT,
        totalCount: filteredRooms.value.length,
        overscan: 4,
    }),
);

const colWindow = computed(() =>
    computeVirtualRange({
        scrollOffset: scrollLeft.value,
        viewportSize: Math.max(240, viewportWidth.value - STICKY_COL_WIDTH),
        itemSize: dayWidth.value,
        totalCount: dates.value.length,
        overscan: 3,
    }),
);

const visibleRooms = computed(() => {
    if (rowWindow.value.endIndex < rowWindow.value.startIndex) {
        return [];
    }
    return filteredRooms.value
        .slice(rowWindow.value.startIndex, rowWindow.value.endIndex + 1)
        .map((room, idx) => ({
            ...room,
            rowIndex: rowWindow.value.startIndex + idx,
        }));
});

const visibleDates = computed(() => {
    if (colWindow.value.endIndex < colWindow.value.startIndex) {
        return [];
    }
    return dates.value
        .slice(colWindow.value.startIndex, colWindow.value.endIndex + 1)
        .map((iso, idx) => ({
            iso,
            colIndex: colWindow.value.startIndex + idx,
        }));
});

const timelineTotalWidth = computed(() => dates.value.length * dayWidth.value);

const sameTypeTargetRooms = computed(() => {
    if (!manageBooking.value) return [];
    return (currentChart.value?.rooms ?? []).filter(
        (r) => r.room_type_id === manageBooking.value.room_type_id && r.status !== 'out_of_order',
    );
});

let scrollRafId = null;
let resizeObserver = null;

const updateViewportDimensions = () => {
    const el = gridScrollport.value;
    if (!el) return;
    viewportWidth.value = el.clientWidth || 1024;
    viewportHeight.value = el.clientHeight || 560;
};

const handleScroll = () => {
    if (scrollRafId !== null) return;
    scrollRafId = window.requestAnimationFrame(() => {
        scrollRafId = null;
        const el = gridScrollport.value;
        if (!el) return;
        scrollTop.value = el.scrollTop;
        scrollLeft.value = el.scrollLeft;
    });
};

onMounted(() => {
    updateViewportDimensions();
    if (typeof window !== 'undefined' && 'ResizeObserver' in window && gridScrollport.value) {
        resizeObserver = new window.ResizeObserver(() => {
            updateViewportDimensions();
        });
        resizeObserver.observe(gridScrollport.value);
    }
});

onBeforeUnmount(() => {
    if (scrollRafId !== null) {
        window.cancelAnimationFrame(scrollRafId);
    }
    if (resizeObserver) {
        resizeObserver.disconnect();
    }
    stopResizeListeners();
});

watch(filteredRooms, (rooms) => {
    const clamped = clampGridPosition(
        activeRowIndex.value,
        activeColIndex.value,
        rooms.length,
        dates.value.length,
    );
    activeRowIndex.value = clamped.rowIndex;
    activeColIndex.value = clamped.colIndex;
});

const formatDateShort = (iso) => {
    const parts = String(iso).split('-');
    if (parts.length !== 3) return iso;
    return `${parts[2]}/${parts[1]}`;
};

const isToday = (iso) => iso === currentChart.value?.business_date;

const roomStatusDotClass = (status) => {
    if (status === 'inspected') return 'bg-emerald-500';
    if (status === 'clean') return 'bg-sky-500';
    if (status === 'dirty') return 'bg-amber-500';
    return 'bg-rose-600';
};

const loadChartRange = async (startDate, daysCount) => {
    if (!currentChart.value?.property_id) return;
    loading.value = true;
    errorMessage.value = '';
    const endDate = addDays(startDate, Math.max(1, Math.min(60, daysCount)) - 1);

    try {
        const response = await axios.get(
            `/api/reservations/properties/${currentChart.value.property_id}/tape-chart`,
            { params: { start_date: startDate, end_date: endDate } },
        );
        currentChart.value = response.data;
        windowDays.value = response.data.dates?.length ?? daysCount;
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('tape_chart.feedback.load_failed');
    } finally {
        loading.value = false;
    }
};

const refreshChart = async () => {
    if (!currentChart.value) return;
    await loadChartRange(currentChart.value.start_date, windowDays.value);
};

const shiftWindow = async (deltaDays) => {
    if (!currentChart.value) return;
    const nextStart = addDays(currentChart.value.start_date, deltaDays);
    await loadChartRange(nextStart, windowDays.value);
};

const jumpToToday = async () => {
    if (!currentChart.value?.business_date) return;
    await loadChartRange(currentChart.value.business_date, windowDays.value);
};

const changeWindowDays = async (days) => {
    if (!currentChart.value) return;
    windowDays.value = days;
    await loadChartRange(currentChart.value.start_date, days);
};

const bookingBarsForRoom = (roomUnitId) => {
    const list = bookingsByRoomId.value.get(roomUnitId) ?? [];
    const results = [];

    for (const booking of list) {
        const effectiveDeparture =
            resizingState.value && resizingState.value.reservationId === booking.reservation_id
                ? resizingState.value.previewDeparture
                : booking.departure;

        const projection = projectBookingBar(
            { arrival: booking.arrival, departure: effectiveDeparture },
            dates.value,
            dayWidth.value,
        );

        if (!projection.visible) continue;

        results.push({
            booking,
            effectiveDeparture,
            projection,
            presentation: statusPresentation(booking.status),
        });
    }

    return results;
};

// Keyboard roving grid navigation (Arrow keys, Home, End)
const focusCellElement = async (rowIndex, colIndex) => {
    const clamped = clampGridPosition(
        rowIndex,
        colIndex,
        filteredRooms.value.length,
        dates.value.length,
    );
    activeRowIndex.value = clamped.rowIndex;
    activeColIndex.value = clamped.colIndex;

    const el = gridScrollport.value;
    if (el) {
        const targetTop = clamped.rowIndex * ROW_HEIGHT;
        const targetLeft = clamped.colIndex * dayWidth.value;
        if (targetTop < el.scrollTop) {
            el.scrollTop = targetTop;
            scrollTop.value = targetTop;
        } else if (targetTop + ROW_HEIGHT > el.scrollTop + el.clientHeight - ROW_HEIGHT) {
            const nextTop = Math.max(0, targetTop - el.clientHeight + ROW_HEIGHT * 2);
            el.scrollTop = nextTop;
            scrollTop.value = nextTop;
        }
        if (targetLeft < el.scrollLeft) {
            el.scrollLeft = targetLeft;
            scrollLeft.value = targetLeft;
        } else if (targetLeft + dayWidth.value > el.scrollLeft + el.clientWidth - STICKY_COL_WIDTH) {
            const nextLeft = Math.max(0, targetLeft - el.clientWidth + STICKY_COL_WIDTH + dayWidth.value);
            el.scrollLeft = nextLeft;
            scrollLeft.value = nextLeft;
        }
    }

    await nextTick();
    const cellButton = gridScrollport.value?.querySelector(
        `[data-grid-cell="${clamped.rowIndex}:${clamped.colIndex}"]`,
    );
    if (cellButton instanceof window.HTMLElement) {
        cellButton.focus();
    }
};

const handleCellKeydown = (event, rowIndex, colIndex, room, dateIso) => {
    switch (event.key) {
        case 'ArrowRight':
            event.preventDefault();
            focusCellElement(rowIndex, colIndex + 1);
            break;
        case 'ArrowLeft':
            event.preventDefault();
            focusCellElement(rowIndex, colIndex - 1);
            break;
        case 'ArrowDown':
            event.preventDefault();
            focusCellElement(rowIndex + 1, colIndex);
            break;
        case 'ArrowUp':
            event.preventDefault();
            focusCellElement(rowIndex - 1, colIndex);
            break;
        case 'Home':
            event.preventDefault();
            focusCellElement(rowIndex, 0);
            break;
        case 'End':
            event.preventDefault();
            focusCellElement(rowIndex, dates.value.length - 1);
            break;
        case 'Enter':
        case ' ':
            event.preventDefault();
            openQuickCreate(room, dateIso);
            break;
        default:
            break;
    }
};

// Quick Create modal
const openQuickCreate = (room = null, dateIso = null) => {
    errorMessage.value = '';
    const defaultStart = dateIso || currentChart.value?.business_date || dates.value[0] || '';
    const defaultEnd = defaultStart ? addDays(defaultStart, 1) : '';
    const defaultRoomType = room?.room_type_id ?? roomTypes.value[0]?.id ?? '';
    const defaultRatePlan = ratePlans.value[0]?.id ?? '';
    const defaultGuest = guestOptions.value[0]?.id ?? '';

    createForm.value = {
        room_type_id: defaultRoomType ? String(defaultRoomType) : '',
        room_unit_id: room && room.status !== 'out_of_order' ? String(room.room_unit_id) : '',
        rate_plan_id: defaultRatePlan ? String(defaultRatePlan) : '',
        guest_id: defaultGuest ? String(defaultGuest) : '',
        arrival: defaultStart,
        departure: defaultEnd,
        adults: 2,
        children: 0,
    };

    createDialog.value?.showModal();
};

const closeQuickCreate = () => {
    createDialog.value?.close();
};

const submitQuickCreate = async () => {
    if (!currentChart.value?.property_id) return;
    createSubmitting.value = true;
    errorMessage.value = '';
    statusMessage.value = '';

    const idempotencyKey = `tc-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;

    try {
        const res = await axios.post('/api/reservations', {
            property_id: currentChart.value.property_id,
            room_type_id: Number(createForm.value.room_type_id),
            rate_plan_id: Number(createForm.value.rate_plan_id),
            guest_id: Number(createForm.value.guest_id),
            arrival: createForm.value.arrival,
            departure: createForm.value.departure,
            adults: Number(createForm.value.adults),
            children: Number(createForm.value.children),
            idempotency_key: idempotencyKey,
        });

        const createdId = res.data?.id;
        if (createdId && createForm.value.room_unit_id) {
            try {
                await axios.post(`/api/reservations/${createdId}/room-units`, {
                    room_type_id: Number(createForm.value.room_type_id),
                    room_unit_id: Number(createForm.value.room_unit_id),
                });
            } catch (assignErr) {
                errorMessage.value =
                    assignErr?.response?.data?.message || t('tape_chart.feedback.assign_warning');
            }
        }

        closeQuickCreate();
        await refreshChart();
        statusMessage.value = t('tape_chart.feedback.created');
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('tape_chart.feedback.action_failed');
    } finally {
        createSubmitting.value = false;
    }
};

// Move / Assign / Extend actions
const performMoveOrAssign = async (booking, targetRoom) => {
    if (targetRoom.status === 'out_of_order') {
        errorMessage.value = t('tape_chart.feedback.room_ooo');
        return;
    }
    if (booking.room_type_id !== targetRoom.room_type_id) {
        errorMessage.value = t('tape_chart.feedback.room_type_mismatch');
        return;
    }
    if (booking.room_unit_id === targetRoom.room_unit_id) {
        return;
    }

    busyReservationId.value = booking.reservation_id;
    errorMessage.value = '';
    statusMessage.value = '';

    try {
        if (booking.room_unit_id) {
            await axios.post(`/api/reservations/${booking.reservation_id}/room-units/move`, {
                from_room_type_id: booking.room_type_id,
                to_room_type_id: targetRoom.room_type_id,
                room_unit_id: targetRoom.room_unit_id,
            });
        } else {
            await axios.post(`/api/reservations/${booking.reservation_id}/room-units`, {
                room_type_id: booking.room_type_id,
                room_unit_id: targetRoom.room_unit_id,
            });
        }

        await refreshChart();
        statusMessage.value = t('tape_chart.feedback.moved', {
            code: booking.code,
            room: targetRoom.number,
        });
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('tape_chart.feedback.action_failed');
    } finally {
        busyReservationId.value = null;
    }
};

const performDateUpdate = async (booking, nextArrival, nextDeparture, { skipReassign = false } = {}) => {
    if (diffDays(nextArrival, nextDeparture) < 1) {
        errorMessage.value = t('tape_chart.feedback.invalid_dates');
        return false;
    }

    busyReservationId.value = booking.reservation_id;
    errorMessage.value = '';
    statusMessage.value = '';

    try {
        await axios.patch(`/api/reservations/${booking.reservation_id}`, {
            arrival: nextArrival,
            departure: nextDeparture,
        });

        // ModifyReservationAction clears physical assignment when dates change;
        // re-assign to the same physical room so the booking stays on its row
        // (falls back to unassigned tray with a clear message if conflicted).
        if (booking.room_unit_id && !skipReassign) {
            try {
                await axios.post(`/api/reservations/${booking.reservation_id}/room-units`, {
                    room_type_id: booking.room_type_id,
                    room_unit_id: booking.room_unit_id,
                });
            } catch (reassignErr) {
                errorMessage.value =
                    reassignErr?.response?.data?.message || t('tape_chart.feedback.reassign_warning');
            }
        }

        await refreshChart();
        statusMessage.value = t('tape_chart.feedback.dates_updated', {
            code: booking.code,
            arrival: nextArrival,
            departure: nextDeparture,
        });
        return true;
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('tape_chart.feedback.action_failed');
        return false;
    } finally {
        busyReservationId.value = null;
    }
};

// Drag-and-drop handlers for moving bookings between room rows
const onBookingDragStart = (event, booking) => {
    draggingBooking.value = booking;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(booking.reservation_id));
    }
};

const onBookingDragEnd = () => {
    draggingBooking.value = null;
    dropTargetRoomId.value = null;
};

const onRoomDragOver = (event, room) => {
    if (!draggingBooking.value) return;
    if (room.status === 'out_of_order') return;
    event.preventDefault();
    if (event.dataTransfer) {
        event.dataTransfer.dropEffect =
            draggingBooking.value.room_type_id === room.room_type_id ? 'move' : 'none';
    }
    dropTargetRoomId.value = room.room_unit_id;
};

const onRoomDragLeave = (room) => {
    if (dropTargetRoomId.value === room.room_unit_id) {
        dropTargetRoomId.value = null;
    }
};

const onRoomDrop = async (event, room) => {
    event.preventDefault();
    const booking = draggingBooking.value;
    draggingBooking.value = null;
    dropTargetRoomId.value = null;
    if (!booking) return;
    await performMoveOrAssign(booking, room);
};

// Pointer drag-to-extend handlers on right edge of booking bar
const onResizePointerMove = (event) => {
    if (!resizingState.value) return;
    const deltaPx = event.clientX - resizingState.value.startX;
    const deltaDays = Math.round(deltaPx / dayWidth.value);
    resizingState.value.previewDeparture = computeResizedDeparture(
        resizingState.value.booking,
        deltaDays,
    );
};

const stopResizeListeners = () => {
    if (typeof window === 'undefined') return;
    window.removeEventListener('pointermove', onResizePointerMove);
    window.removeEventListener('pointerup', onResizePointerUp);
    window.removeEventListener('pointercancel', onResizePointerCancel);
};

const onResizePointerCancel = () => {
    resizingState.value = null;
    stopResizeListeners();
};

const onResizePointerUp = async () => {
    const state = resizingState.value;
    resizingState.value = null;
    stopResizeListeners();
    if (!state) return;

    if (state.previewDeparture !== state.booking.departure) {
        await performDateUpdate(state.booking, state.booking.arrival, state.previewDeparture);
    }
};

const startResize = (event, booking) => {
    event.stopPropagation();
    event.preventDefault();
    resizingState.value = {
        reservationId: booking.reservation_id,
        booking,
        startX: event.clientX,
        previewDeparture: booking.departure,
    };
    window.addEventListener('pointermove', onResizePointerMove);
    window.addEventListener('pointerup', onResizePointerUp);
    window.addEventListener('pointercancel', onResizePointerCancel);
};

// Manage Reservation Modal (keyboard accessible move & extend)
const openManageBooking = (booking) => {
    errorMessage.value = '';
    manageBooking.value = booking;
    manageForm.value = {
        room_unit_id: booking.room_unit_id ? String(booking.room_unit_id) : '',
        arrival: booking.arrival,
        departure: booking.departure,
    };
    manageDialog.value?.showModal();
};

const closeManageBooking = () => {
    manageDialog.value?.close();
    manageBooking.value = null;
};

const nudgeManageDeparture = (deltaDays) => {
    if (!manageBooking.value) return;
    manageForm.value.departure = computeResizedDeparture(
        { arrival: manageForm.value.arrival, departure: manageForm.value.departure },
        deltaDays,
    );
};

const submitManageBooking = async () => {
    if (!manageBooking.value) return;
    manageSubmitting.value = true;
    const booking = manageBooking.value;

    try {
        const datesChanged =
            manageForm.value.arrival !== booking.arrival ||
            manageForm.value.departure !== booking.departure;

        const nextRoomUnitId = manageForm.value.room_unit_id
            ? Number(manageForm.value.room_unit_id)
            : null;
        const roomChanged = nextRoomUnitId !== booking.room_unit_id;

        if (datesChanged) {
            const ok = await performDateUpdate(
                booking,
                manageForm.value.arrival,
                manageForm.value.departure,
                { skipReassign: roomChanged },
            );
            if (!ok) {
                return;
            }
        }

        if (roomChanged) {
            if (nextRoomUnitId === null && booking.room_unit_id !== null && !datesChanged) {
                await axios.delete(
                    `/api/reservations/${booking.reservation_id}/room-units/${booking.room_type_id}`,
                );
                await refreshChart();
                statusMessage.value = t('tape_chart.feedback.unassigned', { code: booking.code });
            } else if (nextRoomUnitId !== null) {
                const targetRoom = (currentChart.value?.rooms ?? []).find(
                    (r) => r.room_unit_id === nextRoomUnitId,
                );
                if (targetRoom) {
                    const effectiveBooking = datesChanged
                        ? { ...booking, room_unit_id: null }
                        : booking;
                    await performMoveOrAssign(effectiveBooking, targetRoom);
                }
            }
        }

        closeManageBooking();
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('tape_chart.feedback.action_failed');
    } finally {
        manageSubmitting.value = false;
    }
};
</script>

<template>
    <AppLayout>
        <div class="space-y-4">
            <!-- Header & toolbar -->
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold text-gray-900">
                        {{ t('tape_chart.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-gray-600">
                        <template v-if="currentChart">
                            {{ currentChart.property_name }} · {{ currentChart.start_date }} – {{ currentChart.end_date }}
                        </template>
                        <template v-else>
                            {{ t('tape_chart.subtitle') }}
                        </template>
                    </p>
                </div>

                <div v-if="currentChart" class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-md border border-gray-300 bg-white shadow-xs">
                        <button
                            type="button"
                            class="min-h-10 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            :aria-label="t('tape_chart.controls.prev_window')"
                            @click="shiftWindow(-Math.min(7, windowDays))"
                        >
                            ←
                        </button>
                        <button
                            type="button"
                            class="min-h-10 border-x border-gray-300 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            @click="jumpToToday"
                        >
                            {{ t('tape_chart.controls.today') }}
                        </button>
                        <button
                            type="button"
                            class="min-h-10 px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            :aria-label="t('tape_chart.controls.next_window')"
                            @click="shiftWindow(Math.min(7, windowDays))"
                        >
                            →
                        </button>
                    </div>

                    <div class="inline-flex rounded-md border border-gray-300 bg-white shadow-xs" role="group" :aria-label="t('tape_chart.controls.window_label')">
                        <button
                            v-for="preset in windowPresets"
                            :key="preset"
                            type="button"
                            :aria-pressed="windowDays === preset"
                            :class="[
                                'min-h-10 px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-indigo-600',
                                windowDays === preset
                                    ? 'bg-indigo-600 text-white'
                                    : 'text-gray-700 hover:bg-gray-50',
                            ]"
                            @click="changeWindowDays(preset)"
                        >
                            {{ preset }}d
                        </button>
                    </div>

                    <label for="tape-chart-room-type" class="sr-only">
                        {{ t('tape_chart.controls.room_type_filter') }}
                    </label>
                    <select
                        id="tape-chart-room-type"
                        v-model="selectedRoomTypeId"
                        class="min-h-10 rounded-md border border-gray-300 bg-white px-3 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                    >
                        <option value="all">{{ t('tape_chart.controls.all_room_types') }}</option>
                        <option v-for="rt in roomTypes" :key="rt.id" :value="String(rt.id)">
                            {{ rt.code }} — {{ rt.name }}
                        </option>
                    </select>

                    <button
                        type="button"
                        data-testid="quick-create-btn"
                        class="min-h-10 rounded-md bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        @click="openQuickCreate()"
                    >
                        + {{ t('tape_chart.actions.quick_create') }}
                    </button>
                </div>
            </div>

            <!-- Accessible live feedback -->
            <div
                v-if="statusMessage"
                role="status"
                aria-live="polite"
                class="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm text-emerald-900"
            >
                {{ statusMessage }}
            </div>
            <div
                v-if="errorMessage"
                role="alert"
                aria-live="assertive"
                class="rounded-md border border-rose-200 bg-rose-50 px-4 py-2 text-sm text-rose-900"
            >
                {{ errorMessage }}
            </div>

            <!-- Empty state -->
            <div
                v-if="!currentChart"
                class="rounded-lg border border-gray-200 bg-white p-8 text-center"
            >
                <h2 class="text-lg font-medium text-gray-900">
                    {{ t('tape_chart.empty.no_property_title') }}
                </h2>
                <p class="mt-2 text-sm text-gray-600">
                    {{ t('tape_chart.empty.no_property_body') }}
                </p>
            </div>

            <template v-else>
                <!-- Status legend (color + icon + label) -->
                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-700">
                    <span class="font-medium text-gray-900">{{ t('tape_chart.legend.title') }}:</span>
                    <span
                        v-for="status in legendStatuses"
                        :key="status"
                        :class="[
                            'inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-medium',
                            statusPresentation(status).badgeClass,
                        ]"
                    >
                        <span aria-hidden="true">{{ statusPresentation(status).symbol }}</span>
                        <span>{{ t(`tape_chart.status.${status}`) }}</span>
                    </span>
                    <span class="ml-auto text-gray-500">
                        {{ filteredRooms.length }} {{ t('tape_chart.legend.rooms_count') }} · {{ dates.length }} {{ t('tape_chart.legend.days_count') }}
                    </span>
                </div>

                <!-- Unassigned reservations tray -->
                <section
                    v-if="unassignedBookings.length > 0"
                    :aria-label="t('tape_chart.unassigned.heading')"
                    class="rounded-lg border border-amber-200 bg-amber-50/70 p-3"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-amber-950">
                            {{ t('tape_chart.unassigned.heading') }} ({{ unassignedBookings.length }})
                        </h2>
                        <span class="text-xs text-amber-800">
                            {{ t('tape_chart.unassigned.hint') }}
                        </span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-for="booking in unassignedBookings"
                            :key="booking.reservation_id"
                            type="button"
                            draggable="true"
                            :data-testid="`unassigned-booking-${booking.reservation_id}`"
                            class="inline-flex min-h-10 items-center gap-2 rounded-md border border-amber-300 bg-white px-3 py-1.5 text-left text-xs font-medium text-gray-900 shadow-xs hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            @dragstart="onBookingDragStart($event, booking)"
                            @dragend="onBookingDragEnd"
                            @click="openManageBooking(booking)"
                        >
                            <span aria-hidden="true">{{ statusPresentation(booking.status).symbol }}</span>
                            <span>{{ booking.code }}</span>
                            <span class="text-gray-600">{{ booking.guest_name }}</span>
                            <span class="text-gray-500">({{ booking.arrival }} → {{ booking.departure }})</span>
                        </button>
                    </div>
                </section>

                <!-- Virtualized Tape Chart Grid -->
                <div
                    ref="gridScrollport"
                    data-testid="tape-chart-grid"
                    role="grid"
                    :aria-label="t('tape_chart.grid.aria_label')"
                    :aria-rowcount="filteredRooms.length + 1"
                    :aria-colcount="dates.length + 1"
                    :aria-busy="loading"
                    class="relative h-[60vh] min-h-[380px] w-full overflow-auto rounded-lg border border-gray-300 bg-white shadow-xs"
                    @scroll="handleScroll"
                >
                    <div
                        :style="{
                            width: `${STICKY_COL_WIDTH + timelineTotalWidth}px`,
                            height: `${ROW_HEIGHT + rowWindow.totalSize}px`,
                        }"
                        class="relative"
                    >
                        <!-- Sticky Top Date Header -->
                        <div
                            role="row"
                            aria-rowindex="1"
                            class="sticky top-0 z-30 flex border-b border-gray-300 bg-gray-50"
                            :style="{ height: `${ROW_HEIGHT}px` }"
                        >
                            <div
                                role="columnheader"
                                aria-colindex="1"
                                class="sticky left-0 z-40 flex shrink-0 items-center border-r border-gray-300 bg-gray-100 px-3 text-xs font-semibold uppercase tracking-wide text-gray-700"
                                :style="{ width: `${STICKY_COL_WIDTH}px` }"
                            >
                                {{ t('tape_chart.grid.room_column') }}
                            </div>

                            <div
                                class="relative flex"
                                :style="{ width: `${timelineTotalWidth}px` }"
                            >
                                <div :style="{ width: `${colWindow.offsetBefore}px` }" class="shrink-0" />
                                <div
                                    v-for="col in visibleDates"
                                    :key="col.iso"
                                    role="columnheader"
                                    :aria-colindex="col.colIndex + 2"
                                    :style="{ width: `${dayWidth}px` }"
                                    :class="[
                                        'flex shrink-0 flex-col items-center justify-center border-r border-gray-200 px-1 text-xs',
                                        isToday(col.iso)
                                            ? 'bg-indigo-50 font-semibold text-indigo-900'
                                            : 'text-gray-700',
                                    ]"
                                >
                                    <span>{{ formatDateShort(col.iso) }}</span>
                                    <span class="text-[10px] text-gray-500">{{ col.iso.slice(0, 4) }}</span>
                                </div>
                                <div :style="{ width: `${colWindow.offsetAfter}px` }" class="shrink-0" />
                            </div>
                        </div>

                        <!-- Virtualized Rows Container -->
                        <div :style="{ height: `${rowWindow.offsetBefore}px` }" />

                        <div
                            v-for="room in visibleRooms"
                            :key="room.room_unit_id"
                            role="row"
                            :aria-rowindex="room.rowIndex + 2"
                            :data-testid="`room-row-${room.room_unit_id}`"
                            :style="{ height: `${ROW_HEIGHT}px` }"
                            :class="[
                                'flex border-b border-gray-200',
                                dropTargetRoomId === room.room_unit_id ? 'bg-indigo-50/80' : 'bg-white',
                                room.status === 'out_of_order' ? 'bg-rose-50/50' : '',
                            ]"
                            @dragover="onRoomDragOver($event, room)"
                            @dragleave="onRoomDragLeave(room)"
                            @drop="onRoomDrop($event, room)"
                        >
                            <!-- Sticky Left Room Header -->
                            <div
                                role="rowheader"
                                aria-colindex="1"
                                class="sticky left-0 z-20 flex shrink-0 items-center justify-between border-r border-gray-300 bg-white px-3"
                                :style="{ width: `${STICKY_COL_WIDTH}px` }"
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-900">
                                        <span
                                            :class="['inline-block h-2.5 w-2.5 rounded-full', roomStatusDotClass(room.status)]"
                                            aria-hidden="true"
                                        />
                                        <span class="truncate">{{ room.number }}</span>
                                    </div>
                                    <div class="truncate text-xs text-gray-500">
                                        {{ room.room_type_code }} · {{ t(`housekeeping.status.${room.status}`) }}
                                    </div>
                                </div>
                            </div>

                            <!-- Virtualized Day Cells + Booking Bars Overlay -->
                            <div
                                class="relative flex"
                                :style="{ width: `${timelineTotalWidth}px`, height: `${ROW_HEIGHT}px` }"
                            >
                                <div :style="{ width: `${colWindow.offsetBefore}px` }" class="shrink-0" />

                                <div
                                    v-for="col in visibleDates"
                                    :key="col.iso"
                                    role="gridcell"
                                    :aria-colindex="col.colIndex + 2"
                                    :style="{ width: `${dayWidth}px`, height: `${ROW_HEIGHT}px` }"
                                    :class="[
                                        'shrink-0 border-r border-gray-100',
                                        isToday(col.iso) ? 'bg-indigo-50/30' : '',
                                    ]"
                                >
                                    <button
                                        type="button"
                                        :data-grid-cell="`${room.rowIndex}:${col.colIndex}`"
                                        :data-testid="`cell-${room.room_unit_id}-${col.iso}`"
                                        :tabindex="room.rowIndex === activeRowIndex && col.colIndex === activeColIndex ? 0 : -1"
                                        :aria-label="t('tape_chart.grid.cell_aria', { room: room.number, date: col.iso })"
                                        class="h-full w-full text-left focus-visible:z-10 focus-visible:outline-2 focus-visible:outline-indigo-600 hover:bg-indigo-50/50"
                                        @click="openQuickCreate(room, col.iso)"
                                        @keydown="handleCellKeydown($event, room.rowIndex, col.colIndex, room, col.iso)"
                                    />
                                </div>

                                <div :style="{ width: `${colWindow.offsetAfter}px` }" class="shrink-0" />

                                <!-- Positioned Booking Bars -->
                                <div
                                    v-for="item in bookingBarsForRoom(room.room_unit_id)"
                                    :key="item.booking.reservation_id"
                                    :data-testid="`booking-bar-${item.booking.reservation_id}`"
                                    draggable="true"
                                    :style="{
                                        left: `${item.projection.leftPx}px`,
                                        width: `${item.projection.widthPx}px`,
                                    }"
                                    :class="[
                                        'absolute top-1.5 z-10 flex h-9 items-center justify-between rounded-md border px-2 text-xs font-medium shadow-xs transition-colors',
                                        item.presentation.barClass,
                                        busyReservationId === item.booking.reservation_id ? 'opacity-60' : '',
                                    ]"
                                    @dragstart="onBookingDragStart($event, item.booking)"
                                    @dragend="onBookingDragEnd"
                                >
                                    <button
                                        type="button"
                                        class="flex min-w-0 flex-1 items-center gap-1.5 truncate text-left focus-visible:outline-2 focus-visible:outline-white"
                                        :aria-label="t('tape_chart.grid.booking_aria', {
                                            code: item.booking.code,
                                            guest: item.booking.guest_name,
                                            arrival: item.booking.arrival,
                                            departure: item.effectiveDeparture,
                                            status: t(`tape_chart.status.${item.booking.status}`),
                                        })"
                                        @click.stop="openManageBooking(item.booking)"
                                    >
                                        <span aria-hidden="true">{{ item.presentation.symbol }}</span>
                                        <span class="truncate">{{ item.booking.guest_name }}</span>
                                        <span class="hidden shrink-0 opacity-85 sm:inline">({{ item.booking.code }})</span>
                                    </button>

                                    <button
                                        v-if="item.booking.status === 'confirmed' || item.booking.status === 'pending_payment'"
                                        type="button"
                                        :data-testid="`resize-handle-${item.booking.reservation_id}`"
                                        :aria-label="t('tape_chart.actions.extend_handle', { code: item.booking.code })"
                                        class="ml-1 flex h-7 w-3 shrink-0 cursor-ew-resize items-center justify-center rounded-sm bg-black/15 hover:bg-black/30 focus-visible:outline-2 focus-visible:outline-white"
                                        @pointerdown="startResize($event, item.booking)"
                                        @click.stop="openManageBooking(item.booking)"
                                    >
                                        <span aria-hidden="true">⋮</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div :style="{ height: `${rowWindow.offsetAfter}px` }" />
                    </div>
                </div>
            </template>
        </div>

        <!-- Quick Create Reservation Modal (native <dialog> per Modern Web Guidance) -->
        <dialog
            ref="createDialog"
            data-testid="quick-create-dialog"
            :aria-label="t('tape_chart.create.dialog_title')"
            class="tape-chart-dialog m-auto w-full max-w-lg rounded-lg border border-gray-200 bg-white p-6 shadow-xl backdrop:bg-gray-900/50"
        >
            <h1 class="text-lg font-semibold text-gray-900">
                {{ t('tape_chart.create.dialog_title') }}
            </h1>

            <form class="mt-4 space-y-4" @submit.prevent="submitQuickCreate">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="tc-create-room-type" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.room_type') }}
                        </label>
                        <select
                            id="tc-create-room-type"
                            v-model="createForm.room_type_id"
                            required
                            autofocus
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        >
                            <option v-for="rt in roomTypes" :key="rt.id" :value="String(rt.id)">
                                {{ rt.code }} — {{ rt.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label for="tc-create-rate-plan" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.rate_plan') }}
                        </label>
                        <select
                            id="tc-create-rate-plan"
                            v-model="createForm.rate_plan_id"
                            required
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        >
                            <option v-for="rp in ratePlans" :key="rp.id" :value="String(rp.id)">
                                {{ rp.code }} — {{ rp.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div>
                    <label for="tc-create-guest" class="block text-sm font-medium text-gray-800">
                        {{ t('tape_chart.fields.guest') }}
                    </label>
                    <select
                        id="tc-create-guest"
                        v-model="createForm.guest_id"
                        required
                        class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                    >
                        <option v-for="guest in guestOptions" :key="guest.id" :value="String(guest.id)">
                            {{ guest.name }}
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="tc-create-arrival" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.arrival') }}
                        </label>
                        <input
                            id="tc-create-arrival"
                            v-model="createForm.arrival"
                            type="date"
                            required
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        />
                    </div>
                    <div>
                        <label for="tc-create-departure" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.departure') }}
                        </label>
                        <input
                            id="tc-create-departure"
                            v-model="createForm.departure"
                            type="date"
                            required
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="tc-create-adults" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.adults') }}
                        </label>
                        <input
                            id="tc-create-adults"
                            v-model.number="createForm.adults"
                            type="number"
                            min="1"
                            max="10"
                            required
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        />
                    </div>
                    <div>
                        <label for="tc-create-children" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.children') }}
                        </label>
                        <input
                            id="tc-create-children"
                            v-model.number="createForm.children"
                            type="number"
                            min="0"
                            max="10"
                            required
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        />
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        class="min-h-11 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        @click="closeQuickCreate"
                    >
                        {{ t('shell.common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        data-testid="quick-create-submit"
                        :disabled="createSubmitting"
                        class="min-h-11 rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline-2 focus-visible:outline-indigo-600 disabled:opacity-50"
                    >
                        {{ t('tape_chart.create.submit') }}
                    </button>
                </div>
            </form>
        </dialog>

        <!-- Manage Reservation Modal (Keyboard-accessible Move & Extend) -->
        <dialog
            ref="manageDialog"
            data-testid="manage-booking-dialog"
            :aria-label="t('tape_chart.manage.dialog_title')"
            class="tape-chart-dialog m-auto w-full max-w-lg rounded-lg border border-gray-200 bg-white p-6 shadow-xl backdrop:bg-gray-900/50"
        >
            <template v-if="manageBooking">
                <h1 class="text-lg font-semibold text-gray-900">
                    {{ manageBooking.code }} · {{ manageBooking.guest_name }}
                </h1>
                <p class="mt-1 text-sm text-gray-600">
                    {{ t(`tape_chart.status.${manageBooking.status}`) }}
                </p>

                <form class="mt-4 space-y-4" @submit.prevent="submitManageBooking">
                    <div>
                        <label for="tc-manage-room" class="block text-sm font-medium text-gray-800">
                            {{ t('tape_chart.fields.room_unit') }}
                        </label>
                        <select
                            id="tc-manage-room"
                            v-model="manageForm.room_unit_id"
                            autofocus
                            class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        >
                            <option value="">{{ t('tape_chart.manage.unassigned_option') }}</option>
                            <option
                                v-for="room in sameTypeTargetRooms"
                                :key="room.room_unit_id"
                                :value="String(room.room_unit_id)"
                            >
                                {{ room.number }} ({{ room.room_type_code }})
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="tc-manage-arrival" class="block text-sm font-medium text-gray-800">
                                {{ t('tape_chart.fields.arrival') }}
                            </label>
                            <input
                                id="tc-manage-arrival"
                                v-model="manageForm.arrival"
                                type="date"
                                required
                                :disabled="manageBooking.status === 'checked_in' || manageBooking.status === 'checked_out'"
                                class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600 disabled:bg-gray-100"
                            />
                        </div>
                        <div>
                            <label for="tc-manage-departure" class="block text-sm font-medium text-gray-800">
                                {{ t('tape_chart.fields.departure') }}
                            </label>
                            <input
                                id="tc-manage-departure"
                                v-model="manageForm.departure"
                                type="date"
                                required
                                :disabled="manageBooking.status === 'checked_in' || manageBooking.status === 'checked_out'"
                                class="mt-1 block min-h-11 w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600 disabled:bg-gray-100"
                            />
                        </div>
                    </div>

                    <div
                        v-if="manageBooking.status === 'confirmed' || manageBooking.status === 'pending_payment'"
                        class="flex flex-wrap gap-2"
                    >
                        <button
                            type="button"
                            data-testid="extend-plus-one-btn"
                            class="min-h-10 rounded-md border border-indigo-300 bg-indigo-50 px-3 text-xs font-medium text-indigo-800 hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            @click="nudgeManageDeparture(1)"
                        >
                            {{ t('tape_chart.manage.extend_one_night') }}
                        </button>
                        <button
                            type="button"
                            data-testid="shorten-minus-one-btn"
                            class="min-h-10 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            @click="nudgeManageDeparture(-1)"
                        >
                            {{ t('tape_chart.manage.shorten_one_night') }}
                        </button>
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button
                            type="button"
                            class="min-h-11 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                            @click="closeManageBooking"
                        >
                            {{ t('shell.common.cancel') }}
                        </button>
                        <button
                            type="submit"
                            data-testid="manage-booking-submit"
                            :disabled="manageSubmitting"
                            class="min-h-11 rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline-2 focus-visible:outline-indigo-600 disabled:opacity-50"
                        >
                            {{ t('tape_chart.manage.save') }}
                        </button>
                    </div>
                </form>
            </template>
        </dialog>
    </AppLayout>
</template>

<style>
dialog.tape-chart-dialog:modal {
    overscroll-behavior: contain;
}

dialog.tape-chart-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
}
</style>
