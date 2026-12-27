<script setup lang="ts">
import type { MixingRulesData, SelectItem } from '@/types';

/**
 * The fields for how a set's songs should mix and how much of each is played, changed in place on
 * the form they're given
 */
const props = defineProps<{
    keyRules: SelectItem[];
    errors: Partial<Record<keyof MixingRulesData, string>>;
    /** Leaves out how much of each song is played. */
    onlyMixing?: boolean;
}>();

const rules = defineModel<MixingRulesData>('rules', { required: true });

const { trans, transChoice } = useTrans();

const field = (name: keyof MixingRulesData) =>
    trans(`dj.setlists.mixing.fields.${name}`);

const semitones = (count: number) =>
    transChoice('dj.setlists.mixing.semitones', count);

// A set time for every song replaces the percentage, and is remembered if it's switched back to
let lastSeconds = rules.value.play_seconds ?? 120;

const playTimeMode = computed({
    get: () => (rules.value.play_seconds === null ? 'percent' : 'seconds'),
    set: (mode) => {
        lastSeconds = rules.value.play_seconds ?? lastSeconds;
        rules.value.play_seconds = mode === 'percent' ? null : lastSeconds;
    },
});

const playTimeModes = computed(() =>
    ['percent', 'seconds'].map((value) => ({
        value,
        label: trans(`dj.setlists.mixing.play_time_modes.${value}`),
    })),
);

const keyRuleItems = computed(() =>
    props.keyRules.map((rule) => ({
        ...rule,
        description: trans(`dj.setlists.mixing.rules.${rule.value}`),
    })),
);

const shiftItems = computed(() =>
    [0, 1, 2].map((value) => ({ value, label: semitones(value) })),
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <UFormField :label="field('key_rule')" :error="errors.key_rule">
            <URadioGroup v-model="rules.key_rule" :items="keyRuleItems" />
            <div
                v-if="rules.key_rule !== 'off'"
                class="border-primary mt-4 flex flex-col gap-4 border-l-2 pl-4"
            >
                <UFormField :error="errors.key_required">
                    <USwitch
                        v-model="rules.key_required"
                        :label="field('key_required')"
                        :description="
                            trans('dj.setlists.mixing.key_required_help')
                        "
                    />
                </UFormField>
                <UFormField
                    :label="field('key_shift')"
                    :help="trans('dj.setlists.mixing.key_shift_help')"
                    :error="errors.key_shift"
                >
                    <USelect
                        v-model="rules.key_shift"
                        :items="shiftItems"
                        class="w-full"
                    />
                </UFormField>
            </div>
        </UFormField>
        <UFormField
            :label="field('max_bpm_change')"
            :help="trans('dj.setlists.mixing.max_bpm_change_help')"
            :error="errors.max_bpm_change"
        >
            <UInputNumber
                v-model="rules.max_bpm_change"
                :min="0.5"
                :max="50"
                :step="0.5"
                :format-options="{
                    style: 'unit',
                    unit: 'percent',
                }"
                class="w-40"
            />
        </UFormField>
        <UFormField :error="errors.allow_half_time">
            <USwitch
                v-model="rules.allow_half_time"
                :label="field('allow_half_time')"
                :description="trans('dj.setlists.mixing.allow_half_time_help')"
            />
        </UFormField>
        <UFormField
            v-if="!onlyMixing"
            :label="trans('dj.setlists.mixing.fields.play_time')"
            :help="trans('dj.setlists.mixing.play_time_help')"
        >
            <URadioGroup v-model="playTimeMode" :items="playTimeModes" />
            <div
                class="border-primary mb-2 mt-4 flex flex-col gap-4 border-l-2 pl-4"
            >
                <UFormField
                    v-if="playTimeMode === 'percent'"
                    :label="field('play_percent')"
                    :error="errors.play_percent"
                >
                    <UInputNumber
                        v-model="rules.play_percent"
                        :min="10"
                        :max="100"
                        :step="5"
                        :format-options="{
                            style: 'unit',
                            unit: 'percent',
                        }"
                        class="w-40"
                    />
                </UFormField>
                <UFormField
                    v-else
                    :label="field('play_seconds')"
                    :error="errors.play_seconds"
                >
                    <UInputNumber
                        v-model="rules.play_seconds"
                        :min="15"
                        :max="1200"
                        :step="15"
                        class="w-40"
                    />
                </UFormField>
            </div>
        </UFormField>
    </div>
</template>
