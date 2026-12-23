import type { MaybeRefOrGetter } from 'vue';
import type { SongTagListData } from '@/types';

/** A tag to choose, or its category's heading, which has no value. */
export type SongTagItem = { type?: 'label'; label: string; value?: number };

/**
 * Tags' names by ID, and the tags to choose from by category: those still offered, and any hidden one
 * already chosen
 */
export function useSongTagItems(
    categories: MaybeRefOrGetter<SongTagListData[]>,
    chosen: MaybeRefOrGetter<number[]>,
) {
    const { trans } = useTrans();

    /** Each tag's name, with an energy level saying what it is. */
    const tagNames = computed(
        () =>
            new Map(
                toValue(categories).flatMap((category) =>
                    category.tags.map((tag) => [
                        tag.id,
                        category.is_fixed
                            ? trans('dj.songs.tags.energy_short', {
                                  level: tag.name,
                              })
                            : tag.name,
                    ]),
                ),
            ),
    );

    const tagItems = computed<SongTagItem[][]>(() =>
        toValue(categories)
            .map((category) => ({
                label: category.label,
                tags: category.tags.filter(
                    (tag) => !tag.is_hidden || toValue(chosen).includes(tag.id),
                ),
            }))
            .filter((group) => group.tags.length)
            .map((group) => [
                { type: 'label', label: group.label },
                ...group.tags.map((tag) => ({
                    label: tagNames.value.get(tag.id) ?? tag.name,
                    value: tag.id,
                })),
            ]),
    );

    return { tagNames, tagItems };
}
