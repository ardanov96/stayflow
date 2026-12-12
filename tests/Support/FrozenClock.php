<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Carbon;

/**
 * The frozen clock of the tests.
 *
 * A test that writes a stay date as a literal is a test that expires:
 * the inventory window only accepts the dates that are in the future of
 * the property (docs/ARCHITECTURE.md 5.1), so the day the literal falls
 * into the past, the test fails for a reason that has nothing to do with
 * what it tests.
 *
 * The tests freeze the clock instead of moving their dates. A frozen
 * clock is deterministic (ENGINEERING_STANDARDS 5: *tests are
 * deterministic: freeze time*), and the literals in the test keep
 * meaning what the author wrote: "the first of November", not "the
 * first of November of the year the test happens to run in".
 *
 * Laravel resets the frozen clock between the tests on its own: the
 * tearDownTheTestEnvironment of the framework calls Carbon::setTestNow(),
 * so a test that freezes the clock does not leak it into the next one.
 */
final class FrozenClock
{
    /**
     * The instant every test that books a stay freezes the clock at.
     *
     * It is a little before the first of November 2026, which is the
     * date the stay fixtures of the suite are written against, and it is
     * in the time of the hotel (Asia/Makassar, the timezone of the
     * property factory) so the day of the property is unambiguous.
     */
    public const BOOKING_INSTANT = '2026-10-31 10:00:00';

    /**
     * The timezone of the properties of the test suite.
     */
    public const TIMEZONE = 'Asia/Makassar';

    /**
     * Freeze the clock at the booking instant.
     *
     * The clock is frozen in the time of the property, so the day of the
     * property is the same no matter the timezone of the server.
     */
    public static function freeze(): void
    {
        Carbon::setTestNow(
            Carbon::parse(self::BOOKING_INSTANT, self::TIMEZONE)
        );
    }
}
