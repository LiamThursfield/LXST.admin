<script setup lang="ts">
import ErrorPage from '@/components/ErrorPage.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';

/** The 4xx/5xx error page (App\Support\ErrorPages): in the admin when signed in, standalone otherwise. */
defineOptions({
    layout: (h: any, page: any) =>
        page.props.withAdminLayout ? h(AdminLayout, () => page) : page,
});

defineProps<{
    status: number;
    title: string;
    description: string;
    backLabel: string;
    homeUrl: string | null;
    homeLabel: string | null;
    withAdminLayout: boolean;
}>();
</script>

<template>
    <ErrorPage
        :status="status"
        :title="title"
        :description="description"
        :back-label="backLabel"
        :home-url="homeUrl"
        :home-label="homeLabel"
        :with-admin-layout="withAdminLayout"
    />
</template>
