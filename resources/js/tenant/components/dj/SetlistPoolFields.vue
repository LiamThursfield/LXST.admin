<script setup lang="ts">
import type {
    PlaylistLibraryData,
    SelectItem,
    SetlistPoolChoices,
    SongTagOptionsData,
} from '@/types';
import SearchPicker from './SearchPicker.vue';

/**
 * The fields for which songs a set is picked from, changed in place on the choices they're given
 */
const props = defineProps<{
    tagMatches: SelectItem[];
    tagCategories: SongTagOptionsData[];
    playlistLibraries: PlaylistLibraryData[];
    gigs: SelectItem[];
    preferences: Array<SelectItem & { description?: string }>;
    preferenceHelp: string;
    /** The problem with a field, if any. */
    errorOf: (field: string) => string | undefined;
}>();

const choices = defineModel<SetlistPoolChoices>('choices', { required: true });

const { trans } = useTrans();

const label = (key: string) => trans(`dj.setlists.builder.${key}`);

/** Something to choose, or the heading above a group of them, which has no value. */
type GroupedItem = {
    type?: 'label';
    label: string;
    description?: string;
    value?: number;
};

const tagGroups = computed<GroupedItem[][]>(() =>
    props.tagCategories
        .map((category) => ({
            ...category,
            tags: category.tags.filter((tag) => !tag.is_hidden),
        }))
        .filter((category) => !category.is_single && category.tags.length)
        .map((category) => [
            { type: 'label' as const, label: category.label },
            ...category.tags.map((tag) => ({ value: tag.id, label: tag.name })),
        ]),
);

const energyItems = [1, 2, 3, 4, 5].map((level) => ({
    value: level,
    label: String(level),
}));

const playlistGroups = computed<GroupedItem[][]>(() =>
    props.playlistLibraries.map((library) => [
        ...(props.playlistLibraries.length > 1
            ? [{ type: 'label' as const, label: library.name }]
            : []),
        ...library.playlists.map((playlist) => ({
            value: playlist.id,
            label: playlist.name,
            description: playlist.folders.join(' › ') || undefined,
        })),
    ]),
);
</script>

<template>
    <!-- min-w-0 so a long list of choices is cut short, instead of widening the card's grid -->
    <div class="flex min-w-0 flex-col gap-6">
        <UFormField :label="label('fields.tags')" :error="errorOf('tags')">
            <USelectMenu
                v-model="choices.tags"
                :items="tagGroups"
                value-key="value"
                multiple
                class="w-full"
                :placeholder="label('any')"
                :search-input="{
                    placeholder: trans('dj.songs.tags.search'),
                }"
            >
                <template #empty>
                    {{ trans('dj.songs.tags.no_results') }}
                </template>
            </USelectMenu>
            <div
                v-if="choices.tags.length > 1"
                class="border-primary mt-4 border-l-2 pl-4"
            >
                <UFormField
                    :label="label('fields.tag_match')"
                    :help="label(`tag_match_help.${choices.tagMatch}`)"
                    :error="errorOf('tag_match')"
                >
                    <USelect
                        v-model="choices.tagMatch"
                        :items="tagMatches"
                        class="w-full sm:w-60"
                    />
                </UFormField>
            </div>
        </UFormField>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <UFormField
                :label="label('fields.energy')"
                :error="errorOf('energy')"
            >
                <USelect
                    v-model="choices.energy"
                    :items="energyItems"
                    multiple
                    class="w-full"
                    :placeholder="label('any')"
                />
            </UFormField>
            <UFormField
                :label="label('fields.bpm_min')"
                :error="errorOf('bpm_min')"
            >
                <UInputNumber
                    v-model="choices.bpmMin"
                    :min="1"
                    :max="999"
                    class="w-full"
                    :placeholder="label('any')"
                />
            </UFormField>
            <UFormField
                :label="label('fields.bpm_max')"
                :error="errorOf('bpm_max')"
            >
                <UInputNumber
                    v-model="choices.bpmMax"
                    :min="1"
                    :max="999"
                    class="w-full"
                    :placeholder="label('any')"
                />
            </UFormField>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <UFormField
                :label="label('fields.duration_min')"
                :error="errorOf('duration_min')"
            >
                <UInputNumber
                    v-model="choices.durationMin"
                    :min="0"
                    :max="600"
                    :step="0.5"
                    :step-snapping="false"
                    class="w-full"
                    :placeholder="label('any')"
                />
            </UFormField>
            <UFormField
                :label="label('fields.duration_max')"
                :error="errorOf('duration_max')"
            >
                <UInputNumber
                    v-model="choices.durationMax"
                    :min="0"
                    :max="600"
                    :step="0.5"
                    :step-snapping="false"
                    class="w-full"
                    :placeholder="label('any')"
                />
            </UFormField>
        </div>

        <UFormField
            :label="label('fields.artists')"
            :help="label('artists_help')"
            :error="errorOf('artists')"
        >
            <SearchPicker
                v-model="choices.artists"
                record="artist"
                :placeholder="label('add_artist')"
            />
        </UFormField>

        <UFormField
            v-if="playlistLibraries.length"
            :label="label('fields.playlists')"
            :error="errorOf('playlists')"
        >
            <USelectMenu
                v-model="choices.playlists"
                :items="playlistGroups"
                value-key="value"
                multiple
                :filter-fields="['label', 'description']"
                :ui="{ itemDescription: 'whitespace-normal' }"
                class="w-full"
                :placeholder="label('any')"
                :search-input="{
                    placeholder: trans('dj.songs.filters.playlist_search'),
                }"
            >
                <template #empty>
                    {{ trans('dj.songs.filters.playlist_none') }}
                </template>
            </USelectMenu>
        </UFormField>

        <UFormField
            v-if="gigs.length"
            :label="label('fields.exclude_gigs')"
            :error="errorOf('exclude_gigs')"
        >
            <USelectMenu
                v-model="choices.excludedGigs"
                :items="gigs"
                value-key="value"
                multiple
                class="w-full"
                :placeholder="label('none')"
            />
        </UFormField>

        <UFormField
            :label="label('fields.preference')"
            :help="preferenceHelp"
            :error="errorOf('preference')"
        >
            <URadioGroup v-model="choices.preference" :items="preferences" />
        </UFormField>
    </div>
</template>
