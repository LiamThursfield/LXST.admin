/** A date on the given timezone's clock, e.g. "15 Oct 2026" */
export function formatDate(iso: string, timezone: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        dateStyle: 'medium',
        timeZone: timezone,
    });
}

/** Whole calendar days from now until the time, as the given timezone counts them */
export function daysUntil(iso: string, timezone: string): number {
    // en-CA formats dates as YYYY-MM-DD, which Date reads as UTC midnight
    const day = new Intl.DateTimeFormat('en-CA', { timeZone: timezone });

    return Math.round(
        (Date.parse(day.format(new Date(iso))) -
            Date.parse(day.format(new Date()))) /
            86_400_000,
    );
}
