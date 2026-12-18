<script setup lang="ts">
import { create } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/TagSetController';
import RowActions from '@/components/RowActions.vue';
import type { TagSetData } from '@/types';

defineProps<{
    columns: Array<{
        accessorKey: string;
        header: string;
    }>;
    tagSets: { data: TagSetData[] };
    canCreate: boolean;
}>();

const { trans } = useTrans();
</script>

<template>
    <ListLayout
        :title="trans('dj.tag_sets.title')"
        :columns="columns"
        :rows="tagSets.data"
        link-column="name"
        :empty-title="trans('dj.tag_sets.empty')"
        :empty-description="trans('dj.tag_sets.description')"
        :create-label="canCreate ? trans('dj.tag_sets.create') : undefined"
        :create-href="canCreate ? create.url() : undefined"
    >
        <template #name-cell="{ row }">
            <span class="flex items-center gap-2">
                {{ row.original.name }}
                <UBadge
                    v-if="row.original.is_default"
                    color="primary"
                    variant="subtle"
                    size="sm"
                    :label="trans('dj.tag_sets.default')"
                />
            </span>
        </template>

        <template #tags-cell="{ row }">
            <span class="flex flex-wrap gap-1">
                <UBadge
                    v-for="tag in row.original.tags"
                    :key="tag"
                    color="neutral"
                    variant="outline"
                    size="sm"
                    :label="tag"
                />
            </span>
        </template>

        <template #actions-cell="{ row }">
            <RowActions
                v-if="row.original.actions"
                :actions="row.original.actions"
            />
        </template>
    </ListLayout>
</template>
