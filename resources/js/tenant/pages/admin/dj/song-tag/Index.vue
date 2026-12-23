<script setup lang="ts">
import type { SongTagListData } from '@/types';
import SongTagCategoryCard from './components/SongTagCategoryCard.vue';

defineProps<{
    categories: SongTagListData[];
    canManage: boolean;
}>();

const { trans } = useTrans();
</script>

<template>
    <RecordLayout
        :title="trans('dj.song_tags.title')"
        :breadcrumbs="[{ label: trans('dj.song_tags.title') }]"
    >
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
    </RecordLayout>
</template>
