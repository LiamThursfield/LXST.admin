<script setup lang="ts">
// Imported explicitly, as the generated component types don't include UTabs
import UTabs from '@nuxt/ui/components/Tabs.vue';
import {
    useArtistRunItems,
    useArtistRunLimit,
} from '@/tenant/components/dj/artistRun';
import SetlistMixingRulesFields from '@/tenant/components/dj/SetlistMixingRulesFields.vue';
import SetlistPoolFields from '@/tenant/components/dj/SetlistPoolFields.vue';
import { startingOptions } from '@/tenant/composables/dj/useLiveSuggestions';
import type {
    LiveSuggestionOptions,
    LiveSuggestionSetup,
    MixingRulesData,
    SelectItem,
} from '@/types';

/**
 * What live suggestions pick from: a few options that are quick to change during a set, or all of
 * them. Nothing changes until they're applied.
 */
const props = defineProps<{
    options: LiveSuggestionOptions;
    setup: LiveSuggestionSetup;
    gigs: SelectItem[];
    errors: Record<string, string>;
    loading: boolean;
}>();

const emit = defineEmits<{ apply: [options: LiveSuggestionOptions] }>();

const open = defineModel<boolean>('open', { required: true });

const { trans } = useTrans();

const label = (key: string) => trans(`dj.queue.live.options.${key}`);
const field = (key: string) => trans(`dj.setlists.builder.fields.${key}`);

/** The options as they're being changed, with the gig's mixing rules filled in. */
type Draft = LiveSuggestionOptions & { mixingRules: MixingRulesData };

const copyOf = (options: LiveSuggestionOptions): Draft =>
    JSON.parse(
        JSON.stringify({
            ...options,
            mixingRules: options.mixingRules ?? props.setup.mixing_rules,
        }),
    );

const draft = ref<Draft>(copyOf(props.options));

watch(open, (isOpen) => {
    if (isOpen) {
        draft.value = copyOf(props.options);
    }
});

useArtistRunLimit(
    () => draft.value,
    () => props.setup.max_artist_run,
);

const modes = computed(() =>
    (['quick', 'full'] as const).map((value) => ({
        value,
        label: label(value),
    })),
);
const countItems = computed(() =>
    props.setup.suggestion_counts.map((value) => ({
        value,
        label: String(value),
    })),
);
const artistRunItems = useArtistRunItems();

/** The problem with a field, or with one of the things chosen in it. */
const errorOf = (name: string) =>
    props.errors[name] ??
    Object.entries(props.errors).find(([key]) =>
        key.startsWith(`${name}.`),
    )?.[1];

const mixingErrors = computed(() =>
    Object.fromEntries(
        Object.entries(props.errors)
            .filter(([key]) => key.startsWith('mixing_rules.'))
            .map(([key, message]) => [key.slice(13), message]),
    ),
);

function reset() {
    draft.value = {
        ...copyOf(startingOptions(props.setup)),
        mode: draft.value.mode,
    };
}

function apply() {
    const { mixingRules, ...rest } = draft.value;
    const isUnchanged =
        JSON.stringify(mixingRules) ===
        JSON.stringify(props.setup.mixing_rules);

    // Rules that are still the setlist's follow it if it changes
    emit('apply', { ...rest, mixingRules: isUnchanged ? null : mixingRules });
}
</script>

<template>
    <USlideover
        v-model:open="open"
        :title="label('title')"
        :description="label('help')"
        :ui="{ content: 'sm:max-w-lg' }"
    >
        <template #body>
            <div class="flex flex-col gap-6">
                <div class="flex flex-col gap-2">
                    <UTabs
                        v-model="draft.mode"
                        :items="modes"
                        :content="false"
                        size="lg"
                        class="w-full"
                    />
                    <p v-if="draft.mode === 'quick'" class="text-muted text-sm">
                        {{ label('quick_help') }}
                    </p>
                </div>

                <UFormField
                    :label="field('suggestions')"
                    :error="errorOf('suggestions')"
                >
                    <USelect
                        v-model="draft.suggestions"
                        :items="countItems"
                        class="w-full"
                    />
                </UFormField>

                <SetlistPoolFields
                    v-model:choices="draft.pool"
                    :tag-matches="setup.tag_matches"
                    :tag-categories="setup.tag_categories"
                    :playlist-libraries="setup.playlist_libraries"
                    :gigs="gigs"
                    :preferences="setup.preferences"
                    :preference-help="
                        trans('dj.setlists.builder.suggestion_preference_help')
                    "
                    :error-of="errorOf"
                    :quick="draft.mode === 'quick'"
                />

                <template v-if="draft.mode === 'full'">
                    <UFormField
                        :label="field('max_artist_run')"
                        :error="errorOf('max_artist_run')"
                    >
                        <USelect
                            v-model="draft.maxArtistRun"
                            :items="artistRunItems"
                            class="w-full"
                        />
                    </UFormField>

                    <USeparator />

                    <h3 class="text-highlighted font-semibold">
                        {{ trans('dj.setlists.mixing.title') }}
                    </h3>
                    <SetlistMixingRulesFields
                        v-model:rules="draft.mixingRules"
                        :key-rules="setup.key_rules"
                        :errors="mixingErrors"
                        only-mixing
                    />
                </template>
            </div>
        </template>

        <template #footer>
            <div class="flex w-full items-center justify-between gap-2">
                <UButton
                    size="lg"
                    color="neutral"
                    variant="ghost"
                    :label="label('reset')"
                    @click="reset"
                />
                <UButton
                    size="lg"
                    :loading="loading"
                    :label="label('apply')"
                    @click="apply"
                />
            </div>
        </template>
    </USlideover>
</template>
