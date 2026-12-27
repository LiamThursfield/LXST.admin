<script setup lang="ts">
import type { BadgeProps } from '@nuxt/ui';
import type { MixData, TransitionRating } from '@/types';

/**
 * How one song on a setlist mixes into the next: its rating, and the BPM and key behind it
 */
const props = defineProps<{
    transition: MixData;
    /** Whether the setlist's mixing rules look at keys. */
    ratesKeys: boolean;
    /** Bigger text, for booth mode. */
    large?: boolean;
}>();

const { trans, transChoice } = useTrans();

const colors: Record<TransitionRating, BadgeProps['color']> = {
    good: 'success',
    ok: 'warning',
    clash: 'error',
    unknown: 'neutral',
};

function signed(value: number): string {
    return value > 0 ? `+${value}` : String(value);
}

const bpm = computed(() =>
    props.transition.bpm_change === null
        ? trans('dj.setlists.transitions.no_bpm')
        : trans('dj.setlists.transitions.bpm', {
              change: signed(props.transition.bpm_change),
          }),
);

const tempo = computed(() =>
    props.transition.tempo === 'half' || props.transition.tempo === 'double'
        ? trans(`dj.setlists.transitions.${props.transition.tempo}`)
        : null,
);

const key = computed(() => {
    if (!props.ratesKeys) {
        return null;
    }

    const { key_match: match, key_shift: shift } = props.transition;

    if (match === null) {
        return trans('dj.setlists.transitions.no_key');
    }

    return match === 'shifted'
        ? transChoice('dj.setlists.transitions.shifted', Math.abs(shift), {
              shift: signed(shift),
          })
        : trans(`dj.setlists.transitions.keys.${match}`);
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 py-1.5">
        <UIcon
            name="i-lucide-arrow-down"
            class="text-dimmed size-4 shrink-0"
            aria-hidden="true"
        />
        <UBadge
            :color="colors[transition.rating]"
            variant="subtle"
            :size="large ? 'lg' : 'sm'"
        >
            {{ trans(`enums.transition_rating.${transition.rating}`) }}
        </UBadge>
        <span class="text-muted" :class="large ? 'text-base' : 'text-xs'">
            {{ [bpm, tempo, key].filter(Boolean).join(' · ') }}
        </span>
    </div>
</template>
