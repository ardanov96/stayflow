/**
 * Pure virtualization, date-math, and booking-bar layout utilities for the PMS Tape Chart (P2-06).
 *
 * Kept free of Vue and DOM APIs so it can be unit-tested directly with `node --test`
 * and stays deterministic across browser timezones.
 */

const MS_PER_DAY = 86_400_000;

/**
 * Parse a `YYYY-MM-DD` business date into UTC midnight timestamp (ms).
 *
 * @param {string} iso
 * @returns {number}
 */
export function parseIsoDateUtc(iso) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso ?? ''));
    if (!match) {
        return Number.NaN;
    }
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    return Date.UTC(year, month - 1, day);
}

/**
 * Format a UTC timestamp (ms) back to `YYYY-MM-DD`.
 *
 * @param {number} utcMs
 * @returns {string}
 */
export function formatIsoDateUtc(utcMs) {
    const d = new Date(utcMs);
    const y = String(d.getUTCFullYear()).padStart(4, '0');
    const m = String(d.getUTCMonth() + 1).padStart(2, '0');
    const day = String(d.getUTCDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

/**
 * Shift an ISO business date by `deltaDays` calendar days.
 *
 * @param {string} iso
 * @param {number} deltaDays
 * @returns {string}
 */
export function addDays(iso, deltaDays) {
    const base = parseIsoDateUtc(iso);
    if (Number.isNaN(base)) {
        return iso;
    }
    return formatIsoDateUtc(base + Math.trunc(deltaDays) * MS_PER_DAY);
}

/**
 * Signed difference in calendar days (`endIso - startIso`).
 *
 * @param {string} startIso
 * @param {string} endIso
 * @returns {number}
 */
export function diffDays(startIso, endIso) {
    const start = parseIsoDateUtc(startIso);
    const end = parseIsoDateUtc(endIso);
    if (Number.isNaN(start) || Number.isNaN(end)) {
        return 0;
    }
    return Math.round((end - start) / MS_PER_DAY);
}

/**
 * Compute a 1D virtualized slice window `[startIndex, endIndex]` (inclusive)
 * for fixed-size rows or columns.
 *
 * @param {{
 *   scrollOffset: number,
 *   viewportSize: number,
 *   itemSize: number,
 *   totalCount: number,
 *   overscan?: number
 * }} params
 * @returns {{
 *   startIndex: number,
 *   endIndex: number,
 *   offsetBefore: number,
 *   offsetAfter: number,
 *   totalSize: number
 * }}
 */
export function computeVirtualRange({
    scrollOffset,
    viewportSize,
    itemSize,
    totalCount,
    overscan = 3,
}) {
    if (totalCount <= 0 || itemSize <= 0) {
        return {
            startIndex: 0,
            endIndex: -1,
            offsetBefore: 0,
            offsetAfter: 0,
            totalSize: 0,
        };
    }

    const totalSize = totalCount * itemSize;
    const safeOffset = Math.max(0, Math.min(scrollOffset, Math.max(0, totalSize - viewportSize)));
    const safeViewport = Math.max(itemSize, viewportSize);

    const rawStart = Math.floor(safeOffset / itemSize) - overscan;
    const rawEnd = Math.ceil((safeOffset + safeViewport) / itemSize) - 1 + overscan;

    const startIndex = Math.max(0, Math.min(totalCount - 1, rawStart));
    const endIndex = Math.max(startIndex, Math.min(totalCount - 1, rawEnd));

    const offsetBefore = startIndex * itemSize;
    const renderedSize = (endIndex - startIndex + 1) * itemSize;
    const offsetAfter = Math.max(0, totalSize - offsetBefore - renderedSize);

    return {
        startIndex,
        endIndex,
        offsetBefore,
        offsetAfter,
        totalSize,
    };
}

/**
 * Project a booking span `[arrival, departure)` onto the visible chart date list.
 *
 * @param {{ arrival: string, departure: string }} booking
 * @param {string[]} dates
 * @param {number} dayWidth
 * @returns {{
 *   visible: boolean,
 *   startCol: number,
 *   endCol: number,
 *   leftPx: number,
 *   widthPx: number,
 *   clippedStart: boolean,
 *   clippedEnd: boolean,
 *   nights: number
 * }}
 */
export function projectBookingBar(booking, dates, dayWidth) {
    if (!dates || dates.length === 0) {
        return {
            visible: false,
            startCol: 0,
            endCol: 0,
            leftPx: 0,
            widthPx: 0,
            clippedStart: false,
            clippedEnd: false,
            nights: 0,
        };
    }

    const chartStart = dates[0];
    const chartLength = dates.length;
    const rawStart = diffDays(chartStart, booking.arrival);
    const rawEnd = diffDays(chartStart, booking.departure);
    const nights = Math.max(1, diffDays(booking.arrival, booking.departure));

    if (rawEnd <= 0 || rawStart >= chartLength) {
        return {
            visible: false,
            startCol: rawStart,
            endCol: rawEnd,
            leftPx: 0,
            widthPx: 0,
            clippedStart: rawStart < 0,
            clippedEnd: rawEnd > chartLength,
            nights,
        };
    }

    const startCol = Math.max(0, rawStart);
    const endCol = Math.min(chartLength, rawEnd);
    const spanCols = Math.max(1, endCol - startCol);

    return {
        visible: true,
        startCol,
        endCol,
        leftPx: startCol * dayWidth + 2,
        widthPx: Math.max(24, spanCols * dayWidth - 4),
        clippedStart: rawStart < 0,
        clippedEnd: rawEnd > chartLength,
        nights,
    };
}

/**
 * Compute a new departure date when dragging the right edge by `deltaDays`,
 * enforcing a minimum stay of 1 night (`departure > arrival`).
 *
 * @param {{ arrival: string, departure: string }} booking
 * @param {number} deltaDays
 * @returns {string}
 */
export function computeResizedDeparture(booking, deltaDays) {
    const candidate = addDays(booking.departure, deltaDays);
    if (diffDays(booking.arrival, candidate) < 1) {
        return addDays(booking.arrival, 1);
    }
    return candidate;
}

/**
 * Clamp keyboard focus coordinates inside a `(rowCount × colCount)` grid.
 *
 * @param {number} rowIndex
 * @param {number} colIndex
 * @param {number} rowCount
 * @param {number} colCount
 * @returns {{ rowIndex: number, colIndex: number }}
 */
export function clampGridPosition(rowIndex, colIndex, rowCount, colCount) {
    return {
        rowIndex: Math.max(0, Math.min(Math.max(0, rowCount - 1), rowIndex)),
        colIndex: Math.max(0, Math.min(Math.max(0, colCount - 1), colIndex)),
    };
}

/**
 * Accessible status styles combining high-contrast color with a distinct non-color symbol
 * (WCAG 1.4.1 Use of Color).
 *
 * @param {string} status
 * @returns {{ barClass: string, badgeClass: string, symbol: string }}
 */
export function statusPresentation(status) {
    switch (status) {
        case 'checked_in':
            return {
                barClass: 'bg-emerald-600 text-white border-emerald-800 hover:bg-emerald-700',
                badgeClass: 'bg-emerald-100 text-emerald-900 border-emerald-300',
                symbol: '▶',
            };
        case 'confirmed':
            return {
                barClass: 'bg-indigo-600 text-white border-indigo-800 hover:bg-indigo-700',
                badgeClass: 'bg-indigo-100 text-indigo-900 border-indigo-300',
                symbol: '●',
            };
        case 'pending_payment':
            return {
                barClass: 'bg-amber-500 text-gray-950 border-amber-700 hover:bg-amber-600',
                badgeClass: 'bg-amber-100 text-amber-900 border-amber-300',
                symbol: '◷',
            };
        case 'checked_out':
            return {
                barClass: 'bg-slate-600 text-white border-slate-800 hover:bg-slate-700',
                badgeClass: 'bg-slate-100 text-slate-900 border-slate-300',
                symbol: '✓',
            };
        case 'out_of_order':
            return {
                barClass: 'bg-rose-700 text-white border-rose-900',
                badgeClass: 'bg-rose-100 text-rose-900 border-rose-300',
                symbol: '✕',
            };
        default:
            return {
                barClass: 'bg-gray-600 text-white border-gray-800 hover:bg-gray-700',
                badgeClass: 'bg-gray-100 text-gray-900 border-gray-300',
                symbol: '•',
            };
    }
}
