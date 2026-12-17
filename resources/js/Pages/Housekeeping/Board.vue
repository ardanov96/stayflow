<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    board: {
        type: Object,
        default: null,
    },
});

const { t } = useI18n();

const currentBoard = ref(props.board);
const activeStatusFilter = ref('all');
const statusMessage = ref('');
const errorMessage = ref('');
const busyRoomId = ref(null);

const oooDialog = ref(null);
const oooRoom = ref(null);
const oooStartDate = ref('');
const oooEndDate = ref('');
const oooReason = ref('');
const oooSubmitting = ref(false);

const filters = ['all', 'dirty', 'clean', 'inspected', 'out_of_order'];

const summaryCards = [
    { key: 'dirty', badge: 'bg-amber-50 text-amber-800 border-amber-200' },
    { key: 'clean', badge: 'bg-sky-50 text-sky-800 border-sky-200' },
    { key: 'inspected', badge: 'bg-emerald-50 text-emerald-800 border-emerald-200' },
    { key: 'out_of_order', badge: 'bg-rose-50 text-rose-800 border-rose-200' },
];

const filteredRooms = computed(() => {
    const rooms = currentBoard.value?.rooms ?? [];
    if (activeStatusFilter.value === 'all') {
        return rooms;
    }
    return rooms.filter((room) => room.status === activeStatusFilter.value);
});

const statusBadgeClass = (status) => {
    if (status === 'dirty') return 'bg-amber-100 text-amber-900 border-amber-300';
    if (status === 'clean') return 'bg-sky-100 text-sky-900 border-sky-300';
    if (status === 'inspected') return 'bg-emerald-100 text-emerald-900 border-emerald-300';
    return 'bg-rose-100 text-rose-900 border-rose-300';
};

const statusIcon = (status) => {
    if (status === 'dirty') return '!';
    if (status === 'clean') return '✓';
    if (status === 'inspected') return '★';
    return '✕';
};

const refreshBoard = async () => {
    if (!currentBoard.value?.property_id) return;
    const response = await axios.get(`/api/housekeeping/properties/${currentBoard.value.property_id}/board`);
    currentBoard.value = response.data;
};

const setRoomStatus = async (room, nextStatus) => {
    busyRoomId.value = room.room_unit_id;
    errorMessage.value = '';
    statusMessage.value = '';

    try {
        await axios.patch(`/api/housekeeping/room-units/${room.room_unit_id}/status`, {
            status: nextStatus,
        });
        await refreshBoard();
        statusMessage.value = t('housekeeping.feedback.status_updated');
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('housekeeping.feedback.action_failed');
    } finally {
        busyRoomId.value = null;
    }
};

const completeTask = async (room, task) => {
    busyRoomId.value = room.room_unit_id;
    errorMessage.value = '';
    statusMessage.value = '';

    try {
        await axios.patch(`/api/housekeeping/tasks/${task.id}/status`, {
            status: 'completed',
        });
        await refreshBoard();
        statusMessage.value = t('housekeeping.feedback.task_completed');
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('housekeeping.feedback.action_failed');
    } finally {
        busyRoomId.value = null;
    }
};

const openOooDialog = (room) => {
    oooRoom.value = room;
    const today = currentBoard.value?.business_date ?? '';
    oooStartDate.value = today;
    oooEndDate.value = today;
    oooReason.value = '';
    errorMessage.value = '';
    oooDialog.value?.showModal();
};

const closeOooDialog = () => {
    oooDialog.value?.close();
    oooRoom.value = null;
};

const submitOoo = async () => {
    if (!oooRoom.value) return;
    oooSubmitting.value = true;
    errorMessage.value = '';
    statusMessage.value = '';

    try {
        await axios.post(`/api/housekeeping/room-units/${oooRoom.value.room_unit_id}/out-of-order`, {
            start_date: oooStartDate.value,
            end_date: oooEndDate.value,
            reason: oooReason.value,
        });
        closeOooDialog();
        await refreshBoard();
        statusMessage.value = t('housekeeping.feedback.ooo_marked');
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('housekeeping.feedback.action_failed');
    } finally {
        oooSubmitting.value = false;
    }
};

const releaseOoo = async (room, range) => {
    busyRoomId.value = room.room_unit_id;
    errorMessage.value = '';
    statusMessage.value = '';

    try {
        await axios.delete(`/api/housekeeping/out-of-order/${range.id}`);
        await refreshBoard();
        statusMessage.value = t('housekeeping.feedback.ooo_released');
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || t('housekeeping.feedback.action_failed');
    } finally {
        busyRoomId.value = null;
    }
};
</script>

<template>
    <AppLayout>
        <header class="mb-6">
            <h1 class="text-2xl font-semibold text-gray-900">
                {{ t('housekeeping.board.title') }}
            </h1>
            <p class="mt-1 text-sm text-gray-600">
                {{ currentBoard ? currentBoard.property_name : t('housekeeping.board.subtitle') }}
            </p>
        </header>

        <div
            v-if="statusMessage"
            role="status"
            aria-live="polite"
            class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
        >
            {{ statusMessage }}
        </div>

        <div
            v-if="errorMessage"
            role="alert"
            class="mb-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
        >
            {{ errorMessage }}
        </div>

        <section v-if="!currentBoard" class="rounded-lg border border-gray-200 bg-white p-6">
            <h2 class="text-base font-semibold text-gray-900">{{ t('housekeeping.board.empty_property_title') }}</h2>
            <p class="mt-2 text-sm text-gray-600">{{ t('housekeeping.board.empty_property_body') }}</p>
        </section>

        <template v-else>
            <section class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    v-for="card in summaryCards"
                    :key="card.key"
                    class="rounded-lg border p-4"
                    :class="card.badge"
                >
                    <h2 class="text-xs font-medium uppercase tracking-wide">
                        {{ t(`housekeeping.status.${card.key}`) }}
                    </h2>
                    <p class="mt-2 text-2xl font-semibold">
                        {{ currentBoard.summary[card.key] ?? 0 }}
                    </p>
                </div>
            </section>

            <nav class="mb-5 flex flex-wrap gap-2" :aria-label="t('housekeeping.board.filter_label')">
                <button
                    v-for="filterKey in filters"
                    :key="filterKey"
                    type="button"
                    :aria-pressed="activeStatusFilter === filterKey"
                    class="min-h-12 rounded-md border px-4 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                    :class="
                        activeStatusFilter === filterKey
                            ? 'border-indigo-600 bg-indigo-600 text-white'
                            : 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50'
                    "
                    @click="activeStatusFilter = filterKey"
                >
                    {{ t(`housekeeping.filters.${filterKey}`) }}
                </button>
            </nav>

            <section v-if="filteredRooms.length === 0" class="rounded-lg border border-gray-200 bg-white p-6">
                <p class="text-sm text-gray-600">{{ t('housekeeping.board.empty_rooms') }}</p>
            </section>

            <ul v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
                <li
                    v-for="room in filteredRooms"
                    :key="room.room_unit_id"
                    class="flex flex-col justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-xs"
                >
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900">
                                    {{ t('housekeeping.room.label') }} {{ room.number }}
                                </h2>
                                <p class="text-xs text-gray-600">
                                    {{ room.room_type_name }}
                                </p>
                            </div>

                            <span
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-medium"
                                :class="statusBadgeClass(room.status)"
                            >
                                <span aria-hidden="true">{{ statusIcon(room.status) }}</span>
                                {{ t(`housekeeping.status.${room.status}`) }}
                            </span>
                        </div>

                        <p class="mt-2 text-xs font-medium text-gray-700">
                            {{ t(`housekeeping.occupancy.${room.occupancy_state}`) }}
                        </p>

                        <div v-if="room.out_of_order_ranges.length > 0" class="mt-3 space-y-2">
                            <div
                                v-for="range in room.out_of_order_ranges"
                                :key="range.id"
                                class="rounded-md border border-rose-200 bg-rose-50 p-2.5 text-xs text-rose-900"
                            >
                                <p class="font-medium">{{ range.start_date }} — {{ range.end_date }}</p>
                                <p class="mt-0.5">{{ range.reason }}</p>
                                <button
                                    type="button"
                                    :disabled="busyRoomId === room.room_unit_id"
                                    class="mt-2 min-h-12 w-full rounded-md border border-rose-300 bg-white px-3 py-2 text-xs font-semibold text-rose-800 hover:bg-rose-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                                    @click="releaseOoo(room, range)"
                                >
                                    {{ t('housekeeping.actions.release_ooo') }}
                                </button>
                            </div>
                        </div>

                        <div v-if="room.tasks.length > 0" class="mt-3 space-y-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">
                                {{ t('housekeeping.tasks.heading') }}
                            </h3>
                            <ul class="space-y-2" role="list">
                                <li
                                    v-for="task in room.tasks"
                                    :key="task.id"
                                    class="flex items-center justify-between gap-2 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-xs"
                                >
                                    <div>
                                        <p class="font-medium text-gray-900">
                                            {{ t(`housekeeping.task_types.${task.type}`) }}
                                        </p>
                                        <p class="text-gray-600">{{ task.due_on }}</p>
                                    </div>
                                    <button
                                        type="button"
                                        :disabled="busyRoomId === room.room_unit_id"
                                        class="min-h-12 rounded-md bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                                        @click="completeTask(room, task)"
                                    >
                                        {{ t('housekeeping.actions.complete_task') }}
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2 border-t border-gray-100 pt-3">
                        <button
                            v-if="room.status !== 'clean' && room.status !== 'out_of_order'"
                            type="button"
                            :disabled="busyRoomId === room.room_unit_id"
                            class="min-h-12 rounded-md border border-sky-300 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-900 hover:bg-sky-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600"
                            @click="setRoomStatus(room, 'clean')"
                        >
                            {{ t('housekeeping.actions.mark_clean') }}
                        </button>

                        <button
                            v-if="room.status !== 'inspected' && room.status !== 'out_of_order'"
                            type="button"
                            :disabled="busyRoomId === room.room_unit_id"
                            class="min-h-12 rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-900 hover:bg-emerald-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                            @click="setRoomStatus(room, 'inspected')"
                        >
                            {{ t('housekeeping.actions.mark_inspected') }}
                        </button>

                        <button
                            v-if="room.status !== 'dirty' && room.status !== 'out_of_order'"
                            type="button"
                            :disabled="busyRoomId === room.room_unit_id"
                            class="min-h-12 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600"
                            @click="setRoomStatus(room, 'dirty')"
                        >
                            {{ t('housekeeping.actions.mark_dirty') }}
                        </button>

                        <button
                            type="button"
                            :disabled="busyRoomId === room.room_unit_id"
                            class="min-h-12 rounded-md border border-rose-300 bg-white px-3 py-2 text-xs font-semibold text-rose-800 hover:bg-rose-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                            @click="openOooDialog(room)"
                        >
                            {{ t('housekeeping.actions.mark_ooo') }}
                        </button>
                    </div>
                </li>
            </ul>
        </template>

        <dialog
            ref="oooDialog"
            :aria-label="t('housekeeping.ooo.dialog_title')"
            class="m-auto w-full max-w-md rounded-lg border border-gray-200 bg-white p-6 shadow-xl backdrop:bg-gray-900/50"
        >
            <h2 class="text-lg font-semibold text-gray-900">
                {{ t('housekeeping.ooo.dialog_title') }}
            </h2>

            <form class="mt-4 space-y-4" @submit.prevent="submitOoo">
                <div>
                    <label for="ooo-start-date" class="block text-sm font-medium text-gray-800">
                        {{ t('housekeeping.ooo.start_date') }}
                    </label>
                    <input
                        id="ooo-start-date"
                        v-model="oooStartDate"
                        name="start_date"
                        type="date"
                        required
                        class="mt-1 block min-h-12 w-full rounded-md border border-gray-300 px-3 py-2 text-base text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                    />
                </div>

                <div>
                    <label for="ooo-end-date" class="block text-sm font-medium text-gray-800">
                        {{ t('housekeeping.ooo.end_date') }}
                    </label>
                    <input
                        id="ooo-end-date"
                        v-model="oooEndDate"
                        name="end_date"
                        type="date"
                        required
                        class="mt-1 block min-h-12 w-full rounded-md border border-gray-300 px-3 py-2 text-base text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                    />
                </div>

                <div>
                    <label for="ooo-reason" class="block text-sm font-medium text-gray-800">
                        {{ t('housekeeping.ooo.reason') }}
                    </label>
                    <input
                        id="ooo-reason"
                        v-model="oooReason"
                        name="reason"
                        type="text"
                        required
                        maxlength="255"
                        class="mt-1 block min-h-12 w-full rounded-md border border-gray-300 px-3 py-2 text-base text-gray-900 focus-visible:outline-2 focus-visible:outline-indigo-600"
                    />
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        class="min-h-12 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-indigo-600"
                        @click="closeOooDialog"
                    >
                        {{ t('shell.common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="oooSubmitting"
                        class="min-h-12 rounded-md bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-rose-600"
                    >
                        {{ t('housekeeping.ooo.submit') }}
                    </button>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
