// P2-06 acceptance: Tape Chart E2E tests for 100 rooms x 60 days virtualization,
// quick create, move, extend, keyboard navigation, and accessibility.
// Run with: npm run test:e2e (requires dev server on $E2E_BASE_URL).

import { test, expect } from '@playwright/test';

/**
 * Stateful in-browser API mock wired to the deterministic 100-room x 60-day
 * non-production harness (`/_testing/tape-chart`) so E2E tests exercise the
 * real built Vue 3 + Inertia bundle without external DB coupling.
 */
async function attachStatefulTapeChartApi(page) {
    const start = new Date(Date.UTC(2026, 10, 10));
    const dates = Array.from({ length: 60 }, (_, idx) => {
        const d = new Date(start.getTime() + idx * 86_400_000);
        return d.toISOString().slice(0, 10);
    });

    const rooms = Array.from({ length: 100 }, (_, idx) => {
        const i = idx + 1;
        const roomTypeId = i <= 50 ? 1 : 2;
        return {
            room_unit_id: 100 + i,
            room_type_id: roomTypeId,
            room_type_code: roomTypeId === 1 ? 'DLX' : 'VILLA',
            room_type_name: roomTypeId === 1 ? 'Deluxe King' : 'Pool Villa',
            number: String(100 + i).padStart(3, '0'),
            floor: String(Math.floor((i - 1) / 20) + 1),
            status: i === 3 ? 'out_of_order' : i % 3 === 0 ? 'dirty' : 'inspected',
            occupancy_state: i === 1 ? 'occupied' : 'vacant',
        };
    });

    const state = {
        nextId: 502,
        bookings: [
            {
                reservation_id: 501,
                code: 'SF-E2E-001',
                status: 'confirmed',
                source: 'pms',
                guest_id: 1,
                guest_name: 'Putu Wijaya',
                arrival: '2026-11-10',
                departure: '2026-11-12',
                adults: 2,
                children: 0,
                room_type_id: 1,
                rate_plan_id: 1,
                room_unit_id: 101,
                total_minor: 2_000_000,
                currency: 'IDR',
                version: 1,
            },
        ],
    };

    const guests = [
        { id: 1, name: 'Putu Wijaya', email: 'putu@example.com' },
        { id: 2, name: 'Maya Santoso', email: 'maya@example.com' },
    ];

    const buildChart = () => ({
        property_id: 1,
        property_name: 'Stayflow Demo Resort',
        currency: 'IDR',
        timezone: 'Asia/Makassar',
        business_date: '2026-11-10',
        start_date: dates[0],
        end_date: dates[59],
        dates,
        room_types: [
            { id: 1, code: 'DLX', name: 'Deluxe King', total_units: 50 },
            { id: 2, code: 'VILLA', name: 'Pool Villa', total_units: 50 },
        ],
        rate_plans: [{ id: 1, code: 'BAR', name: 'Best Available Rate' }],
        rooms,
        bookings: state.bookings.filter((b) => b.room_unit_id !== null),
        unassigned: state.bookings.filter((b) => b.room_unit_id === null),
        guests,
    });

    await page.route('**/api/reservations/properties/1/tape-chart**', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify(buildChart()),
        });
    });

    await page.route('**/api/reservations', async (route) => {
        if (route.request().method() !== 'POST') {
            await route.continue();
            return;
        }
        const body = route.request().postDataJSON();
        const id = state.nextId++;
        const guest = guests.find((g) => g.id === Number(body.guest_id)) ?? guests[0];
        state.bookings.push({
            reservation_id: id,
            code: `SF-E2E-${id}`,
            status: 'confirmed',
            source: 'pms',
            guest_id: guest.id,
            guest_name: guest.name,
            arrival: body.arrival,
            departure: body.departure,
            adults: body.adults,
            children: body.children,
            room_type_id: Number(body.room_type_id),
            rate_plan_id: Number(body.rate_plan_id),
            room_unit_id: null,
            total_minor: 1_000_000,
            currency: 'IDR',
            version: 1,
        });
        await route.fulfill({
            status: 201,
            contentType: 'application/json',
            body: JSON.stringify({ id }),
        });
    });

    await page.route('**/api/reservations/*/room-units/move', async (route) => {
        const match = /\/api\/reservations\/(\d+)\/room-units\/move/.exec(route.request().url());
        const id = Number(match[1]);
        const body = route.request().postDataJSON();
        const booking = state.bookings.find((b) => b.reservation_id === id);
        if (booking) {
            booking.room_unit_id = Number(body.room_unit_id);
        }
        await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ id }) });
    });

    await page.route(/\/api\/reservations\/(\d+)\/room-units$/, async (route) => {
        const match = /\/api\/reservations\/(\d+)\/room-units$/.exec(route.request().url());
        const id = Number(match[1]);
        const body = route.request().postDataJSON();
        const booking = state.bookings.find((b) => b.reservation_id === id);
        if (booking) {
            booking.room_unit_id = Number(body.room_unit_id);
        }
        await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ id }) });
    });

    await page.route(/\/api\/reservations\/(\d+)$/, async (route) => {
        if (route.request().method() !== 'PATCH') {
            await route.continue();
            return;
        }
        const match = /\/api\/reservations\/(\d+)$/.exec(route.request().url());
        const id = Number(match[1]);
        const body = route.request().postDataJSON();
        const booking = state.bookings.find((b) => b.reservation_id === id);
        if (booking) {
            booking.arrival = body.arrival;
            booking.departure = body.departure;
            booking.room_unit_id = null;
        }
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({ reservation: booking }),
        });
    });
}

test.describe('Tape Chart UI (P2-06)', () => {
    test('virtualizes 100 rooms x 60 days and scrolls smoothly to room 195', async ({ page }) => {
        await attachStatefulTapeChartApi(page);
        await page.goto('/_testing/tape-chart');

        const grid = page.getByTestId('tape-chart-grid');
        await expect(grid).toBeVisible();
        await expect(grid).toHaveAttribute('role', 'grid');
        await expect(grid).toHaveAttribute('aria-rowcount', '101');
        await expect(grid).toHaveAttribute('aria-colcount', '61');

        // Only a small virtualized window of rows is mounted in the DOM (not all 100)
        const initialMountedRows = await page.locator('[data-testid^="room-row-"]').count();
        expect(initialMountedRows).toBeGreaterThan(5);
        expect(initialMountedRows).toBeLessThan(35);

        // Scroll vertically near the bottom to verify room 195 mounts on demand
        await grid.evaluate((el) => {
            el.scrollTop = 92 * 48;
        });
        await expect(page.getByTestId('room-row-195')).toBeVisible();
    });

    test('supports quick create, move room, and extend stay flows', async ({ page }) => {
        await attachStatefulTapeChartApi(page);
        await page.goto('/_testing/tape-chart');

        // 1. Quick create on room 102, 2026-11-11
        await page.getByTestId('cell-102-2026-11-11').click();
        const createDialog = page.getByTestId('quick-create-dialog');
        await expect(createDialog).toBeVisible();
        await page.locator('#tc-create-guest').selectOption('2');
        await page.getByTestId('quick-create-submit').click();

        await expect(createDialog).toBeHidden();
        await expect(page.getByTestId('booking-bar-502')).toBeVisible();
        await expect(page.getByTestId('booking-bar-502')).toContainText('Maya Santoso');

        // 2. Move booking 501 from room 101 to room 104 and extend by +1 night
        await page.getByTestId('booking-bar-501').locator('button').first().click();
        const manageDialog = page.getByTestId('manage-booking-dialog');
        await expect(manageDialog).toBeVisible();
        await page.locator('#tc-manage-room').selectOption('104');
        await page.getByTestId('extend-plus-one-btn').click();
        await expect(page.locator('#tc-manage-departure')).toHaveValue('2026-11-13');
        await page.getByTestId('manage-booking-submit').click();

        await expect(manageDialog).toBeHidden();
        await expect(page.getByTestId('room-row-104').getByTestId('booking-bar-501')).toBeVisible();
        await expect(page.getByRole('status')).toContainText('SF-E2E-001');
    });

    test('passes keyboard navigation, dialog Esc dismissal, and tablet responsiveness checks', async ({ page }) => {
        await page.setViewportSize({ width: 768, height: 1024 });
        await attachStatefulTapeChartApi(page);
        await page.goto('/_testing/tape-chart');

        // Keyboard roving focus across grid cells + Enter opens native <dialog> + Esc closes it
        const firstCell = page.getByTestId('cell-101-2026-11-10');
        await firstCell.focus();
        await page.keyboard.press('ArrowRight');
        await expect(page.getByTestId('cell-101-2026-11-11')).toBeFocused();
        await page.keyboard.press('ArrowDown');
        await expect(page.getByTestId('cell-102-2026-11-11')).toBeFocused();

        await page.keyboard.press('Enter');
        const createDialog = page.getByTestId('quick-create-dialog');
        await expect(createDialog).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(createDialog).toBeHidden();

        // Semantic landmarks and accessible names present
        await expect(page.getByRole('heading', { level: 1, name: 'Tape chart' })).toBeVisible();
        await expect(page.getByRole('grid')).toBeVisible();
    });
});
