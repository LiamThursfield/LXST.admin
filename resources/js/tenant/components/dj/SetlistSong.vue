<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { BadgeProps } from '@nuxt/ui';
import {
    destroy,
    update,
} from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/SetlistItemController';
import type { SelectItem, SetlistItemData, SetlistSongType } from '@/types';

/**
 * A song on a setlist, with its type and note changed in place. A drag handle goes in the
 * `leading` slot.
 */
const props = defineProps<{
    setlistId: number;
    item: SetlistItemData;
    types: SelectItem[];
    canManage: boolean;
}>();

defineSlots<{
    leading?(): unknown;
}>();

const { trans } = useTrans();

const typeColors: Record<SetlistSongType, BadgeProps['color']> = {
    must_play: 'success',
    maybe: 'info',
    do_not_play: 'error',
};

const route = computed(() => ({
    setlist: props.setlistId,
    item: props.item.id,
}));

function changeType(type: string) {
    router.patch(update.url(route.value), { type }, { preserveScroll: true });
}

function saveNote(event: Event) {
    const note = (event.target as HTMLInputElement).value;

    if ((props.item.note ?? '') !== note) {
        router.patch(
            update.url(route.value),
            { note },
            { preserveScroll: true },
        );
    }
}

function remove() {
    router.delete(destroy.url(route.value), { preserveScroll: true });
}
</script>

<template>
    <div class="flex items-start gap-3 py-2">
        <slot name="leading" />
        <!-- The type and remove button go under the song on small screens -->
        <div
            class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-start sm:gap-3"
        >
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <span class="flex flex-wrap items-center gap-x-2">
                    <Link
                        v-if="item.song_url"
                        :href="item.song_url"
                        class="text-highlighted font-medium hover:underline"
                    >
                        {{ item.title }}
                    </Link>
                    <span v-else class="text-highlighted font-medium">{{
                        item.title || '—'
                    }}</span>
                    <span class="text-muted text-sm">{{ item.artist }}</span>
                    <UBadge
                        v-if="item.is_custom"
                        color="neutral"
                        variant="outline"
                        size="sm"
                    >
                        {{ trans('dj.setlists.custom') }}
                    </UBadge>
                </span>
                <span class="text-muted text-xs">
                    {{
                        [item.bpm, item.key?.camelot, item.duration]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                    <template v-if="item.added_by">
                        ·
                        {{
                            trans('dj.setlists.added_by', {
                                name: item.added_by,
                            })
                        }}
                    </template>
                </span>
                <UInput
                    v-if="canManage"
                    :model-value="item.note ?? ''"
                    size="sm"
                    variant="ghost"
                    class="w-full"
                    :placeholder="trans('dj.setlists.fields.note_placeholder')"
                    :aria-label="trans('dj.setlists.fields.note')"
                    @change="saveNote"
                />
                <span v-else-if="item.note" class="text-sm">{{
                    item.note
                }}</span>
            </div>
            <div v-if="canManage" class="flex shrink-0 items-center gap-1">
                <USelect
                    :model-value="item.type ?? undefined"
                    :items="types"
                    :color="item.type ? typeColors[item.type] : 'neutral'"
                    :highlight="item.type !== null"
                    size="sm"
                    class="w-32"
                    :aria-label="trans('dj.setlists.fields.type')"
                    @update:model-value="(value) => changeType(String(value))"
                />
                <UButton
                    icon="i-lucide-x"
                    size="sm"
                    color="neutral"
                    variant="ghost"
                    :aria-label="trans('dj.setlists.remove')"
                    @click="remove"
                />
            </div>
            <UBadge
                v-else-if="item.type"
                :color="typeColors[item.type]"
                variant="subtle"
                class="shrink-0 self-start"
            >
                {{ types.find((type) => type.value === item.type)?.label }}
            </UBadge>
        </div>
    </div>
</template>
