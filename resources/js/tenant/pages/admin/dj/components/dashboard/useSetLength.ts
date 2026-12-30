/** A set's length in minutes as "2 h 5 min" */
export function useSetLength() {
    const { trans } = useTrans();

    return (minutes: number | null): string => {
        if (minutes === null) {
            return '–';
        }

        return minutes >= 60
            ? trans('dj.stats.tiles.length_value', {
                  hours: Math.floor(minutes / 60),
                  minutes: minutes % 60,
              })
            : trans('dj.stats.tiles.length_minutes', { minutes });
    };
}
