<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { updateMixingRules } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistController';
import { clock } from '@/tenant/components/dj/clock';
import SetlistMixingRulesFields from '@/tenant/components/dj/SetlistMixingRulesFields.vue';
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
                    <SetlistMixingRulesFields
                        :rules="form"
                        :key-rules="keyRules"
                        :errors="form.errors"
                    />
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
