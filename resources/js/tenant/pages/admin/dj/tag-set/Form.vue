<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    index,
    store,
    update,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/TagSetController';
import type { TagSetData } from '@/types';

const props = defineProps<{
    tagSet?: { data: TagSetData };
}>();

const { trans } = useTrans();

const existing = props.tagSet?.data;

const form = useForm({
    name: existing?.name ?? '',
    tags: [...(existing?.tags ?? [])],
    is_default: existing?.is_default ?? false,
});

const title = computed(() =>
    trans(existing ? 'dj.tag_sets.edit' : 'dj.tag_sets.create'),
);

const breadcrumbs = computed(() => [
    { label: trans('dj.tag_sets.title'), to: index.url() },
    { label: existing?.name ?? title.value },
]);

/** The first error on any one tag, when the list itself has none. */
const tagsError = computed(
    () =>
        form.errors.tags ??
        Object.entries(form.errors).find(([key]) =>
            key.startsWith('tags.'),
        )?.[1],
);

function submit() {
    if (existing) {
        form.submit(update(existing.id));
    } else {
        form.submit(store());
    }
}
</script>

<template>
    <EditorLayout
        :title="title"
        :breadcrumbs="breadcrumbs"
        :is-dirty="form.isDirty"
        :processing="form.processing"
        :submit-label="
            existing ? undefined : trans('dj.tag_sets.create_submit')
        "
        narrow
        @submit="submit"
    >
        <UPageCard variant="subtle">
            <UFormField
                :label="trans('dj.tag_sets.fields.name')"
                :error="form.errors.name"
                required
            >
                <UInput v-model="form.name" class="w-full" />
            </UFormField>

            <UFormField
                :label="trans('dj.tag_sets.fields.tags')"
                :help="trans('dj.tag_sets.fields.tags_help')"
                :error="tagsError"
                required
            >
                <UInputTags v-model="form.tags" class="w-full" />
            </UFormField>

            <USwitch
                v-model="form.is_default"
                :label="trans('dj.tag_sets.fields.is_default')"
                :description="trans('dj.tag_sets.fields.is_default_help')"
            />
        </UPageCard>
    </EditorLayout>
</template>
