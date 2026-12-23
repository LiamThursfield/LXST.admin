<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { update } from '@/actions/App/Http/Controllers/Tenant/Admin/Dj/PlaylistTagController';
import { useSongTagItems } from '@/tenant/components/dj/useSongTagItems';
import type { PlaylistTagsData, SongTagListData } from '@/types';

/**
 * The playlists in the DJ's libraries, to link to the tags their songs should get. None are linked
 * until someone does.
 */
const props = defineProps<{
    playlists: PlaylistTagsData[];
    categories: SongTagListData[];
    canManage: boolean;
}>();

const { trans, transChoice } = useTrans();

const isLinked = (playlist: PlaylistTagsData) => playlist.tag_ids.length > 0;

const show = ref<'linked' | 'unlinked'>(
    props.playlists.some(isLinked) ? 'linked' : 'unlinked',
);

const options = computed(() =>
    (['linked', 'unlinked'] as const).map((value) => ({
        value,
        label: trans(`dj.song_tags.playlists.${value}`),
        count: props.playlists.filter(
            (playlist) => isLinked(playlist) === (value === 'linked'),
        ).length,
    })),
);

const search = ref('');

/** Where it is, as playlists in different folders can share a name. */
const place = (playlist: PlaylistTagsData) =>
    [playlist.library, ...playlist.folders].join(' › ');

const shown = computed(() => {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);

    return props.playlists.filter((playlist) => {
        const text = `${place(playlist)} ${playlist.name}`.toLowerCase();

        return (
            isLinked(playlist) === (show.value === 'linked') &&
            words.every((word) => text.includes(word))
        );
    });
});

/** The playlist being linked. It's kept while its modal closes. */
const current = ref<PlaylistTagsData | null>(null);
const open = ref(false);
const form = useForm({ song_tag_ids: [] as number[] });

const { tagNames, tagItems } = useSongTagItems(
    () => props.categories,
    () => current.value?.tag_ids ?? [],
);

function openLink(playlist: PlaylistTagsData) {
    current.value = playlist;
    form.song_tag_ids = [...playlist.tag_ids];
    form.clearErrors();
    open.value = true;
}

function save() {
    if (!current.value) {
        return;
    }

    form.submit(update(current.value.id), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}

function unlink(playlist: PlaylistTagsData) {
    router.put(
        update.url(playlist.id),
        { song_tag_ids: [] },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <p class="text-muted max-w-3xl text-sm">
            {{ trans('dj.song_tags.playlists.description') }}
        </p>

        <p v-if="!playlists.length" class="text-muted text-sm">
            {{ trans('dj.song_tags.playlists.empty') }}
        </p>

        <template v-else>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    :aria-label="trans('dj.song_tags.playlists.show')"
                >
                    <UButton
                        v-for="option in options"
                        :key="option.value"
                        size="sm"
                        color="neutral"
                        :variant="show === option.value ? 'solid' : 'outline'"
                        :label="`${option.label} (${option.count})`"
                        :aria-pressed="show === option.value"
                        @click="show = option.value"
                    />
                </div>
                <UInput
                    v-model="search"
                    size="sm"
                    icon="i-lucide-search"
                    class="w-full sm:w-64"
                    :placeholder="trans('dj.songs.filters.playlist_search')"
                    :aria-label="trans('dj.songs.filters.playlist_search')"
                />
            </div>

            <UCard variant="subtle" :ui="{ body: 'py-2 sm:py-2' }">
                <p v-if="!shown.length" class="text-muted py-2 text-sm">
                    {{
                        search.trim()
                            ? trans('dj.songs.filters.playlist_none')
                            : trans(`dj.song_tags.playlists.none.${show}`)
                    }}
                </p>

                <ul v-else class="divide-default divide-y">
                    <li
                        v-for="playlist in shown"
                        :key="playlist.id"
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm"
                    >
                        <div class="min-w-0 flex-1 basis-40">
                            <p class="text-highlighted wrap-anywhere">
                                {{ playlist.name }}
                            </p>
                            <p class="text-muted wrap-anywhere text-xs">
                                {{ place(playlist) }} ·
                                <Link
                                    :href="playlist.songs_url"
                                    class="hover:underline"
                                >
                                    {{
                                        transChoice(
                                            'dj.song_tags.songs',
                                            playlist.songs_count,
                                            { count: playlist.songs_count },
                                        )
                                    }}
                                </Link>
                            </p>
                        </div>

                        <div
                            v-if="playlist.tag_ids.length"
                            class="flex min-w-0 flex-1 basis-40 flex-wrap gap-1"
                        >
                            <UBadge
                                v-for="id in playlist.tag_ids"
                                :key="id"
                                color="neutral"
                                variant="subtle"
                                :label="tagNames.get(id)"
                            />
                        </div>

                        <div v-if="canManage" class="flex items-center gap-1">
                            <UButton
                                size="sm"
                                color="neutral"
                                variant="outline"
                                :label="
                                    trans(
                                        isLinked(playlist)
                                            ? 'dj.song_tags.names.change'
                                            : 'dj.song_tags.playlists.link',
                                    )
                                "
                                :aria-label="
                                    trans('dj.song_tags.playlists.link_title', {
                                        name: playlist.name,
                                    })
                                "
                                @click="openLink(playlist)"
                            />
                            <UButton
                                v-if="isLinked(playlist)"
                                size="sm"
                                color="neutral"
                                variant="ghost"
                                icon="i-lucide-unlink"
                                :aria-label="
                                    trans('dj.song_tags.playlists.unlink', {
                                        name: playlist.name,
                                    })
                                "
                                @click="unlink(playlist)"
                            />
                        </div>
                    </li>
                </ul>
            </UCard>
        </template>

        <UModal
            v-model:open="open"
            :title="
                trans('dj.song_tags.playlists.link_title', {
                    name: current?.name ?? '',
                })
            "
            :description="
                transChoice(
                    'dj.song_tags.playlists.link_help',
                    current?.songs_count ?? 0,
                    { count: current?.songs_count ?? 0 },
                )
            "
        >
            <template #body>
                <UFormField
                    :label="trans('dj.song_tags.names.fields.tags')"
                    :error="Object.values(form.errors)[0]"
                >
                    <USelectMenu
                        v-model="form.song_tag_ids"
                        :items="tagItems"
                        value-key="value"
                        multiple
                        class="w-full"
                        :placeholder="trans('dj.songs.bulk.choose')"
                        :search-input="{
                            placeholder: trans('dj.songs.tags.search'),
                        }"
                    >
                        <template #empty>
                            {{ trans('dj.songs.tags.no_results') }}
                        </template>
                    </USelectMenu>
                </UFormField>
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
                        :label="trans('common.actions.save')"
                        :disabled="
                            !form.song_tag_ids.length &&
                            !current?.tag_ids.length
                        "
                        :loading="form.processing"
                        @click="save"
                    />
                </div>
            </template>
        </UModal>
    </div>
</template>
