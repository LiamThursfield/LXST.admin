<script setup lang="ts">
// Imported explicitly, as the generated component types don't include UTooltip
import UTooltip from '@nuxt/ui/components/Tooltip.vue';
import { songTagSourceIcons } from '@/tenant/components/dj/songTagSources';
import type { SongListTagData } from '@/types';

/**
 * A song's tags in a list: the energy level, then the first few of the rest, with how many more
 * there are. Tags from Rekordbox or AI have an icon,
 * and AI ones nobody has checked stand out.
 */
const props = withDefaults(
    defineProps<{
        tags: SongListTagData[];
        max?: number;
    }>(),
    { max: 4 },
);

const { trans, transChoice } = useTrans();

function nameOf(tag: SongListTagData): string {
    return tag.category === 'energy'
        ? trans('dj.songs.tags.energy_short', { level: tag.name })
        : tag.name;
}

function sourceOf(tag: SongListTagData): string {
    return tag.needs_review
        ? trans('dj.songs.tags.unchecked')
        : tag.source_label;
}

const ordered = computed(() => [
    ...props.tags.filter((tag) => tag.category === 'energy'),
    ...props.tags.filter((tag) => tag.category !== 'energy'),
]);

const shown = computed(() => ordered.value.slice(0, props.max));
const rest = computed(() => ordered.value.slice(props.max).map(nameOf));
</script>

<template>
    <div class="flex min-w-40 max-w-80 flex-wrap gap-1">
        <UBadge
            v-for="tag in shown"
            :key="tag.id"
            :color="tag.needs_review ? 'primary' : 'neutral'"
            :variant="tag.category === 'energy' ? 'outline' : 'subtle'"
            size="sm"
            :icon="songTagSourceIcons[tag.source]"
            v-bind="tag.source === 'manual' ? {} : { title: sourceOf(tag) }"
        >
            {{ nameOf(tag) }}
            <span v-if="tag.source !== 'manual'" class="sr-only">
                ({{ sourceOf(tag) }})
            </span>
        </UBadge>
        <UTooltip v-if="rest.length" :text="rest.join(', ')">
            <UBadge
                color="neutral"
                variant="soft"
                size="sm"
                tabindex="0"
                :aria-label="`${transChoice('dj.songs.tags.more', rest.length, { count: rest.length })}: ${rest.join(', ')}`"
            >
                +{{ rest.length }}
            </UBadge>
        </UTooltip>
    </div>
</template>
