<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { updateMixingRules } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistController';
import type { MixingRulesData, SelectItem } from '@/types';

/**
 * What a setlist's transitions are rated by and how long its songs are played, edited in a modal
 */
const props = defineProps<{
    setlistId: number;
    rules: MixingRulesData;
    keyRules: SelectItem[];
    canManage: boolean;
}>();

const { trans, transChoice } = useTrans();

const open = ref(false);
const form = useForm<MixingRulesData>({ ...props.rules });

function edit() {
    form.defaults({ ...props.rules });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function save() {
    form.submit(updateMixingRules(props.setlistId), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}

const field = (name: keyof MixingRulesData) =>
    trans(`dj.setlists.mixing.fields.${name}`);

const semitones = (count: number) =>
    transChoice('dj.setlists.mixing.semitones', count);

const facts = computed(() => [
    {
        label: field('key_rule'),
        value: props.keyRules.find(
            (rule) => rule.value === props.rules.key_rule,
        )?.label,
    },
    ...(props.rules.key_rule === 'off'
        ? []
        : [
              {
                  label: field('key_required'),
                  value: trans(
                      props.rules.key_required
                          ? 'dj.setlists.mixing.required'
                          : 'dj.setlists.mixing.preferred',
                  ),
              },
              {
                  label: field('key_shift'),
                  value: semitones(props.rules.key_shift),
              },
          ]),
    {
        label: field('max_bpm_change'),
        value: `${props.rules.max_bpm_change}%`,
    },
    {
        label: field('allow_half_time'),
        value: trans(
            props.rules.allow_half_time
                ? 'dj.setlists.mixing.on'
                : 'dj.setlists.mixing.off',
        ),
    },
    {
        label: trans('dj.setlists.mixing.fields.play_time'),
        value:
            props.rules.play_seconds === null
                ? trans('dj.setlists.mixing.play_percent_value', {
                      percent: props.rules.play_percent,
                  })
                : trans('dj.setlists.mixing.play_seconds_value', {
                      time: clock(props.rules.play_seconds),
                  }),
    },
]);

/** Seconds as e.g. 1:30 */
function clock(seconds: number): string {
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}

// A set time for every song replaces the percentage
const playTimeMode = computed({
    get: () => (form.play_seconds === null ? 'percent' : 'seconds'),
    set: (mode) => {
        form.play_seconds =
            mode === 'percent' ? null : (props.rules.play_seconds ?? 120);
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
    <RecordFacts :title="trans('dj.setlists.mixing.title')" :facts="facts">
        <UButton
            v-if="canManage"
            class="mt-3"
            size="sm"
            color="neutral"
            variant="outline"
            icon="i-lucide-sliders-horizontal"
            :label="trans('dj.setlists.mixing.edit')"
            @click="edit"
        />

        <UModal
            v-model:open="open"
            :title="trans('dj.setlists.mixing.title')"
            :description="trans('dj.setlists.mixing.help')"
        >
            <template #body>
                <form
                    id="setlist-mixing-rules"
                    class="flex flex-col gap-6"
                    @submit.prevent="save"
                >
                    <UFormField
                        :label="field('key_rule')"
                        :error="form.errors.key_rule"
                    >
                        <URadioGroup
                            v-model="form.key_rule"
                            :items="keyRuleItems"
                        />
                        <div
                            v-if="form.key_rule !== 'off'"
                            class="border-primary mt-4 flex flex-col gap-4 border-l-2 pl-4"
                        >
                            <UFormField :error="form.errors.key_required">
                                <USwitch
                                    v-model="form.key_required"
                                    :label="field('key_required')"
                                    :description="
                                        trans(
                                            'dj.setlists.mixing.key_required_help',
                                        )
                                    "
                                />
                            </UFormField>
                            <UFormField
                                :label="field('key_shift')"
                                :help="
                                    trans('dj.setlists.mixing.key_shift_help')
                                "
                                :error="form.errors.key_shift"
                            >
                                <USelect
                                    v-model="form.key_shift"
                                    :items="shiftItems"
                                    class="w-full"
                                />
                            </UFormField>
                        </div>
                    </UFormField>
                    <UFormField
                        :label="field('max_bpm_change')"
                        :help="trans('dj.setlists.mixing.max_bpm_change_help')"
                        :error="form.errors.max_bpm_change"
                    >
                        <UInputNumber
                            v-model="form.max_bpm_change"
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
                    <UFormField :error="form.errors.allow_half_time">
                        <USwitch
                            v-model="form.allow_half_time"
                            :label="field('allow_half_time')"
                            :description="
                                trans('dj.setlists.mixing.allow_half_time_help')
                            "
                        />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.mixing.fields.play_time')"
                        :help="trans('dj.setlists.mixing.play_time_help')"
                    >
                        <URadioGroup
                            v-model="playTimeMode"
                            :items="playTimeModes"
                        />
                        <div
                            class="border-primary mb-2 mt-4 flex flex-col gap-4 border-l-2 pl-4"
                        >
                            <UFormField
                                v-if="playTimeMode === 'percent'"
                                :label="field('play_percent')"
                                :error="form.errors.play_percent"
                            >
                                <UInputNumber
                                    v-model="form.play_percent"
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
                                :error="form.errors.play_seconds"
                            >
                                <UInputNumber
                                    v-model="form.play_seconds"
                                    :min="15"
                                    :max="1200"
                                    :step="15"
                                    class="w-40"
                                />
                            </UFormField>
                        </div>
                    </UFormField>
                </form>
            </template>
            <template #footer>
                <div class="flex w-full justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        :label="trans('common.actions.cancel')"
                        @click="open = false"
                    />
                    <UButton
                        type="submit"
                        form="setlist-mixing-rules"
                        :loading="form.processing"
                        :label="trans('dj.setlists.save')"
                    />
                </div>
            </template>
        </UModal>
    </RecordFacts>
</template>
