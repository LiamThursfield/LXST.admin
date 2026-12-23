<script setup lang="ts">
import type {
    PlaylistTagsData,
    RekordboxNameData,
    SongTagListData,
} from '@/types';
import PlaylistTags from './components/PlaylistTags.vue';
import RekordboxNames from './components/RekordboxNames.vue';
import SongTagCategoryCard from './components/SongTagCategoryCard.vue';

const props = defineProps<{
    categories: SongTagListData[];
    names: RekordboxNameData[];
    playlists: PlaylistTagsData[];
    canManage: boolean;
}>();

const { trans } = useTrans();

const tab = ref('tags');

/** Names waiting for someone to say what they mean. */
const unmatchedCount = computed(
    () => props.names.filter((name) => name.status === 'unmatched').length,
);

const tabs = computed(() => [
    { value: 'tags', label: trans('dj.song_tags.tabs.tags') },
    {
        value: 'names',
        label: trans('dj.song_tags.tabs.names'),
        count: unmatchedCount.value || undefined,
    },
    { value: 'playlists', label: trans('dj.song_tags.tabs.playlists') },
]);
</script>

<template>
    <RecordLayout
        v-model:tab="tab"
        :title="trans('dj.song_tags.title')"
        :breadcrumbs="[{ label: trans('dj.song_tags.title') }]"
        :tabs="tabs"
    >
        <template v-if="tab === 'tags'">
            <p class="text-muted text-sm">
                {{ trans('dj.song_tags.description') }}
            </p>

            <!-- Columns rather than a grid, as the lists' lengths differ a lot -->
            <div class="gap-6 xl:columns-2">
                <SongTagCategoryCard
                    v-for="category in categories"
                    :key="category.value"
                    :category="category"
                    :can-manage="canManage && !category.is_fixed"
                    class="mb-6 break-inside-avoid"
                />
            </div>
        </template>

        <RekordboxNames
            v-else-if="tab === 'names'"
            :names="names"
            :categories="categories"
            :can-manage="canManage"
        />

        <PlaylistTags
            v-else
            :playlists="playlists"
            :categories="categories"
            :can-manage="canManage"
        />
    </RecordLayout>
</template>
