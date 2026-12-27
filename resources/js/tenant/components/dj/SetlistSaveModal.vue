<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { store } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistBuilderController';
import { chosenCopies } from '@/tenant/components/dj/chosenCopies';
import type {
    BuilderSetlistData,
    BuiltSetData,
    MixingRulesData,
    SelectItem,
} from '@/types';

/**
 * Saves a built set: as a new setlist, or over the one it was built from. Songs on that setlist
 * that aren't in the set are listed, to keep or leave off. Songs picked one by one are added after the
 * setlist's own instead, which all stay.
 */
const props = defineProps<{
    set: Pick<BuiltSetData, 'songs'>;
    /** The set is only the songs to add after the setlist's own. */
    isAddition: boolean;
    /** The rules it was built by. */
    mixingRules: MixingRulesData;
    setlist: BuilderSetlistData | null;
    gigId: number | null;
    gigs: SelectItem[];
}>();

const open = defineModel<boolean>('open', { default: false });

const { trans } = useTrans();

type SaveTo = 'new' | 'existing';

const form = useForm({
    // Chosen each time when a setlist's order would change, so it's never overwritten by accident
    save_to: undefined as SaveTo | undefined,
    name: '',
    gig_id: null as number | null,
});

/** Songs on the setlist that aren't in the set. Do not plays always stay on it. */
const leftOver = computed(() => {
    if (props.isAddition) {
        return [];
    }

    const inSet = new Set(props.set.songs.map((song) => song.id));

    return (props.setlist?.items ?? []).filter((item) => {
        if (item.type === 'do_not_play') {
            return false;
        }

        // A song that's on the setlist twice is only in the set once
        return item.song_id === null || !inSet.delete(item.song_id);
    });
});

/** As strings, as the checkboxes need. */
const keptItemIds = ref<string[]>([]);

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        form.clearErrors();

        if (!props.setlist) {
            form.save_to = 'new';
        } else {
            form.save_to = props.isAddition ? 'existing' : undefined;
        }

        form.gig_id = props.gigId;
        form.name = props.setlist
            ? trans('dj.setlists.copy_of', { name: props.setlist.name })
            : '';
        keptItemIds.value = leftOver.value.map((item) => String(item.id));
    },
    { immediate: true },
);

const saveToItems = computed(() =>
    props.setlist
        ? [
              {
                  value: 'existing',
                  label: trans(
                      `dj.setlists.builder.save.${props.isAddition ? 'add' : 'existing'}`,
                      { name: props.setlist.name },
                  ),
                  description: trans(
                      `dj.setlists.builder.save.${props.isAddition ? 'add_help' : 'existing_help'}`,
                  ),
              },
              {
                  value: 'new',
                  label: trans('dj.setlists.builder.save.new'),
                  description: trans(
                      `dj.setlists.builder.save.${props.isAddition ? 'add_copy_help' : 'new_copy_help'}`,
                      { name: props.setlist.name },
                  ),
              },
          ]
        : [],
);

const leftOverItems = computed(() =>
    leftOver.value.map((item) => ({
        value: String(item.id),
        label: item.title || item.artist || '—',
        description: item.title ? (item.artist ?? undefined) : undefined,
    })),
);

const gigItems = computed(() => [
    { value: null, label: trans('dj.setlists.no_gig') },
    ...props.gigs,
]);

function save() {
    form.transform((data) => ({
        ...data,
        setlist_id: props.setlist?.id ?? null,
        add_to_end: props.isAddition,
        song_ids: props.set.songs.map((song) => song.id),
        must_play: props.set.songs
            .filter((song) => song.is_must_play)
            .map((song) => song.id),
        copies: chosenCopies(props.set),
        remove_item_ids: leftOver.value
            .map((item) => item.id)
            .filter((id) => !keptItemIds.value.includes(String(id))),
        mixing_rules: props.mixingRules,
    })).submit(store());
}

/** Problems with the set itself, e.g. a song deleted since it was built. */
const otherError = computed(
    () =>
        Object.entries(form.errors as Record<string, string>).find(
            ([field]) => !['save_to', 'name', 'gig_id'].includes(field),
        )?.[1],
);
</script>

<template>
    <UModal
        v-model:open="open"
        :title="trans('dj.setlists.builder.save.title')"
    >
        <template #body>
            <form
                id="setlist-save-set"
                class="flex flex-col gap-6"
                @submit.prevent="save"
            >
                <UAlert
                    v-if="otherError"
                    color="error"
                    variant="subtle"
                    :description="otherError"
                />

                <URadioGroup
                    v-if="setlist"
                    v-model="form.save_to"
                    :items="saveToItems"
                    :aria-label="trans('dj.setlists.builder.save.title')"
                />

                <div
                    v-if="form.save_to === 'new'"
                    class="flex flex-col gap-4"
                    :class="{ 'border-primary border-l-2 pl-4': setlist }"
                >
                    <UFormField
                        :label="trans('dj.setlists.fields.name')"
                        :help="
                            setlist
                                ? undefined
                                : trans('dj.setlists.builder.save.new_help')
                        "
                        :error="form.errors.name"
                        required
                    >
                        <UInput v-model="form.name" class="w-full" autofocus />
                    </UFormField>
                    <UFormField
                        :label="trans('dj.setlists.fields.gig')"
                        :error="form.errors.gig_id"
                    >
                        <USelectMenu
                            v-model="form.gig_id"
                            :items="gigItems"
                            value-key="value"
                            class="w-full"
                        />
                    </UFormField>
                </div>

                <UCheckboxGroup
                    v-if="setlist && leftOver.length"
                    v-model="keptItemIds"
                    :items="leftOverItems"
                    :legend="trans('dj.setlists.builder.save.left_over')"
                >
                    <template #legend>
                        {{ trans('dj.setlists.builder.save.left_over') }}
                        <span class="text-muted block font-normal">
                            {{
                                trans(
                                    'dj.setlists.builder.save.left_over_help',
                                    { name: setlist.name },
                                )
                            }}
                        </span>
                    </template>
                </UCheckboxGroup>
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
                    form="setlist-save-set"
                    :disabled="!form.save_to"
                    :loading="form.processing"
                    :label="trans('dj.setlists.save')"
                />
            </div>
        </template>
    </UModal>
</template>
