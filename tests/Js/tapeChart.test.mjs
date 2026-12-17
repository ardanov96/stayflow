import test from 'node:test';
import assert from 'node:assert/strict';
import {
    addDays,
    clampGridPosition,
    computeResizedDeparture,
    computeVirtualRange,
    diffDays,
    projectBookingBar,
    statusPresentation,
} from '../../resources/js/lib/tapeChart.js';

test('calendar date arithmetic stays exact across month and leap-year boundaries', () => {
    assert.equal(addDays('2026-11-30', 1), '2026-12-01');
    assert.equal(addDays('2028-02-28', 1), '2028-02-29');
    assert.equal(addDays('2028-02-28', 2), '2028-03-01');
    assert.equal(diffDays('2026-11-10', '2026-11-14'), 4);
    assert.equal(diffDays('2026-11-14', '2026-11-10'), -4);
});

test('computeVirtualRange bounds DOM window for 100 rooms x 60 days with exact spacers', () => {
    const rowSlice = computeVirtualRange({
        scrollOffset: 2400, // row 50
        viewportSize: 560,
        itemSize: 48,
        totalCount: 100,
        overscan: 4,
    });

    const renderedRows = rowSlice.endIndex - rowSlice.startIndex + 1;
    assert.ok(renderedRows <= 22, `Expected <= 22 rendered rows, got ${renderedRows}`);
    assert.equal(
        rowSlice.offsetBefore + renderedRows * 48 + rowSlice.offsetAfter,
        rowSlice.totalSize,
    );
    assert.equal(rowSlice.totalSize, 4800);

    const colSlice = computeVirtualRange({
        scrollOffset: 960, // day 10
        viewportSize: 800,
        itemSize: 96,
        totalCount: 60,
        overscan: 3,
    });

    const renderedCols = colSlice.endIndex - colSlice.startIndex + 1;
    assert.ok(renderedCols <= 17, `Expected <= 17 rendered cols, got ${renderedCols}`);
    assert.equal(
        colSlice.offsetBefore + renderedCols * 96 + colSlice.offsetAfter,
        colSlice.totalSize,
    );
});

test('projectBookingBar computes exact pixel spans and clips stays crossing viewport edges', () => {
    const dates = ['2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14'];

    const inside = projectBookingBar(
        { arrival: '2026-11-11', departure: '2026-11-13' },
        dates,
        96,
    );
    assert.equal(inside.visible, true);
    assert.equal(inside.leftPx, 96 + 2);
    assert.equal(inside.widthPx, 2 * 96 - 4);
    assert.equal(inside.clippedStart, false);
    assert.equal(inside.clippedEnd, false);

    const clipped = projectBookingBar(
        { arrival: '2026-11-08', departure: '2026-11-16' },
        dates,
        96,
    );
    assert.equal(clipped.visible, true);
    assert.equal(clipped.startCol, 0);
    assert.equal(clipped.endCol, 5);
    assert.equal(clipped.clippedStart, true);
    assert.equal(clipped.clippedEnd, true);

    const outside = projectBookingBar(
        { arrival: '2026-11-15', departure: '2026-11-17' },
        dates,
        96,
    );
    assert.equal(outside.visible, false);
});

test('computeResizedDeparture extends and shortens while enforcing minimum 1 night', () => {
    const booking = { arrival: '2026-11-10', departure: '2026-11-12' };
    assert.equal(computeResizedDeparture(booking, 2), '2026-11-14');
    assert.equal(computeResizedDeparture(booking, -1), '2026-11-11');
    assert.equal(computeResizedDeparture(booking, -5), '2026-11-11');
});

test('clampGridPosition bounds keyboard navigation and statusPresentation exposes non-color symbols', () => {
    assert.deepEqual(clampGridPosition(-1, 99, 100, 60), { rowIndex: 0, colIndex: 59 });
    assert.deepEqual(clampGridPosition(120, -3, 100, 60), { rowIndex: 99, colIndex: 0 });

    const statuses = ['confirmed', 'checked_in', 'pending_payment', 'checked_out', 'out_of_order'];
    const symbols = new Set(statuses.map((s) => statusPresentation(s).symbol));
    assert.equal(symbols.size, statuses.length);
});
