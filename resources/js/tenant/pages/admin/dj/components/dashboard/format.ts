import { dateIn, todayIn } from '@/lib/timezone';

/** A date on the given timezone's clock, e.g. "15 Oct 2026" */
export function formatDate(iso: string, timezone: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        dateStyle: 'medium',
        timeZone: timezone,
    });
}

/** Whole calendar days from now until the time, as the given timezone counts them */
export function daysUntil(iso: string, timezone: string): number {
    // Date reads a Y-m-d date as UTC midnight, so the difference is whole days
    return Math.round(
        (Date.parse(dateIn(iso, timezone)) - Date.parse(todayIn(timezone))) /
            86_400_000,
    );
}
