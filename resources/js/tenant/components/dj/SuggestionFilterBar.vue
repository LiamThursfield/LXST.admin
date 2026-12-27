<script setup lang="ts">
import type { SetlistPoolChoices, SongTagOptionsData } from '@/types';
import { filterCount } from './suggestionFilters';

/**
 * Narrows down song suggestions where they're shown: by song or artist, by a few tags with one tap, or
 * by anything else in the panel its button opens. The choices are changed in place.
 */
const props = defineProps<{
    /** The most used tags. Any others chosen are shown after them. */
    quickTags: Array<{ id: number; name: string }>;
    tagCategories: SongTagOptionsData[];
    /** Bigger text and buttons, for booth mode. */
    large?: boolean;
}>();

defineEmits<{ open: [] }>();

const choices = defineModel<SetlistPoolChoices>('choices', { required: true });

const { trans, transChoice } = useTrans();

const label = (key: string) => trans(`dj.setlists.builder.filters.${key}`);

const tags = computed(() => [
    ...props.quickTags,
    ...props.tagCategories
        .flatMap((category) => category.tags)
        .filter(
            ({ id }) =>
                choices.value.tags.includes(id) &&
                !props.quickTags.some((tag) => tag.id === id),
        ),
]);

const count = computed(() => filterCount(choices.value));

function toggle(id: number) {
    choices.value.tags = choices.value.tags.includes(id)
        ? choices.value.tags.filter((tagId) => tagId !== id)
        : [...choices.value.tags, id];
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-3">
        <UInput
            v-model="choices.search"
            icon="i-lucide-search"
            :size="large ? 'xl' : 'lg'"
            class="w-full"
            maxlength="255"
            autocomplete="off"
            :placeholder="label('search')"
            :aria-label="label('search')"
        >
            <template v-if="choices.search" #trailing>
                <UButton
                    color="neutral"
                    variant="link"
                    icon="i-lucide-x"
                    class="p-0"
                    :aria-label="label('clear_search')"
                    @click="choices.search = ''"
                />
            </template>
        </UInput>
        <div class="flex flex-wrap gap-2">
            <div
                v-if="tags.length"
                role="group"
                class="contents"
                :aria-label="label('tags')"
            >
                <UButton
                    v-for="tag in tags"
                    :key="tag.id"
                    :size="large ? 'xl' : 'md'"
                    :color="
                        choices.tags.includes(tag.id) ? 'primary' : 'neutral'
                    "
                    :variant="
                        choices.tags.includes(tag.id) ? 'solid' : 'outline'
                    "
                    :aria-pressed="choices.tags.includes(tag.id)"
                    :label="tag.name"
                    @click="toggle(tag.id)"
                />
            </div>
            <UButton
                :size="large ? 'xl' : 'md'"
                color="neutral"
                variant="outline"
                icon="i-lucide-sliders-horizontal"
                aria-haspopup="dialog"
                @click="$emit('open')"
            >
                {{ label('all') }}
                <UBadge v-if="count" size="sm" variant="subtle">
                    <span aria-hidden="true">{{ count }}</span>
                    <span class="sr-only">
                        {{
                            transChoice(
                                'dj.setlists.builder.filters.count',
                                count,
                                { count },
                            )
                        }}
                    </span>
                </UBadge>
            </UButton>
        </div>
    </div>
</template>
