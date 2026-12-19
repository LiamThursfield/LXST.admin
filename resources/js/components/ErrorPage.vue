<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import UEmpty from '@nuxt/ui/components/Empty.vue';

/**
 * The 4xx/5xx error page (App\Support\ErrorPages), shared by the tenant and central apps' Error
 * pages. Inside the admin (signed in) it fills the dashboard panel; otherwise it stands alone.
 */
const props = defineProps<{
    status: number;
    title: string;
    description: string;
    backLabel: string;
    /** The dashboard when signed in, or the marketing site's home page. None for a tenant's guests. */
    homeUrl: string | null;
    homeLabel: string | null;
    withAdminLayout: boolean;
}>();

/** The tenant's branding: null in the central app, and missing when the shared data failed. */
const site = computed(() => usePage().props.site ?? null);

/** Only offer to go back when there's somewhere in this site to go back to. */
const canGoBack = ref(false);

onMounted(() => {
    canGoBack.value =
        window.history.length > 1 &&
        document.referrer.startsWith(window.location.origin);
});

function goBack(): void {
    window.history.back();
}

const icon = computed(() => {
    switch (props.status) {
        case 401:
        case 403:
            return 'i-lucide-lock';
        case 404:
        case 410:
            return 'i-lucide-search-x';
        case 429:
            return 'i-lucide-timer';
        case 503:
            return 'i-lucide-construction';
        default:
            return props.status >= 500
                ? 'i-lucide-server-crash'
                : 'i-lucide-circle-alert';
    }
});
</script>

<template>
    <UDashboardPanel v-if="withAdminLayout" id="error">
        <template #header>
            <UDashboardNavbar :title="title">
                <template #leading>
                    <UDashboardSidebarCollapse as="button" :disabled="false" />
                </template>
            </UDashboardNavbar>
        </template>

        <template #body>
            <Head :title="title" />
            <div class="flex flex-1 items-center justify-center py-12">
                <UEmpty
                    :icon="icon"
                    :title="`${status} · ${title}`"
                    :description="description"
                    size="xl"
                    variant="naked"
                    class="max-w-lg"
                >
                    <template #actions>
                        <UButton
                            v-if="canGoBack"
                            :label="backLabel"
                            icon="i-lucide-arrow-left"
                            color="neutral"
                            variant="outline"
                            @click="goBack"
                        />
                        <UButton
                            v-if="homeUrl"
                            as="Link"
                            :href="homeUrl"
                            :label="homeLabel ?? undefined"
                            icon="i-lucide-house"
                        />
                    </template>
                </UEmpty>
            </div>
        </template>
    </UDashboardPanel>

    <UApp v-else>
        <Head :title="title">
            <meta name="robots" content="noindex, nofollow" />
        </Head>
        <div
            class="bg-default flex min-h-svh flex-col items-center justify-center gap-10 p-6"
        >
            <img
                v-if="site?.logoUrl"
                :src="site.logoUrl"
                :alt="site.name"
                class="h-10 w-auto"
            />
            <span v-else-if="site" class="text-highlighted text-lg font-bold">{{
                site.name
            }}</span>
            <div v-else class="select-none text-lg">
                <span class="text-primary font-bold">LXST</span
                ><span>.admin</span>
            </div>

            <div class="flex max-w-lg flex-col items-center gap-4 text-center">
                <p
                    class="text-primary text-7xl font-bold tracking-tight sm:text-8xl"
                >
                    {{ status }}
                </p>
                <h1 class="text-highlighted text-2xl font-semibold">
                    {{ title }}
                </h1>
                <p class="text-muted text-pretty">{{ description }}</p>

                <div
                    v-if="canGoBack || homeUrl"
                    class="mt-4 flex flex-wrap justify-center gap-3"
                >
                    <UButton
                        v-if="canGoBack"
                        :label="backLabel"
                        icon="i-lucide-arrow-left"
                        color="neutral"
                        variant="outline"
                        @click="goBack"
                    />
                    <UButton
                        v-if="homeUrl"
                        :href="homeUrl"
                        :label="homeLabel ?? undefined"
                        icon="i-lucide-house"
                    />
                </div>
            </div>
        </div>
    </UApp>
</template>
