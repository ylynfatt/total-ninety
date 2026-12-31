<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import TeamFormFields from '@/components/TeamFormFields.vue';
import { Button } from '@/components/ui/button';
import { create, index, store } from '@/routes/teams';
import type { BreadcrumbItem } from '@/types';

const form = useForm({
    name: '',
    acronym: '',
    year_founded: new Date().getFullYear(),
    home_ground: '',
    city: '',
    country: '',
    manager: '',
    website: '',
    primary_colour: null as string | null,
    secondary_colour: null as string | null,
    logo: null as File | null,
});

const pageBreadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Teams', href: index().url },
    { title: 'Add team', href: create().url },
]);

function submit() {
    form.post(store().url);
}
</script>

<template>
    <Head title="Add team" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 sm:p-6">
        <Breadcrumbs :breadcrumbs="pageBreadcrumbs" />

        <header>
            <h1 class="text-2xl font-semibold tracking-tight">Add team</h1>
            <p class="text-sm text-muted-foreground">
                Teams are shared across the app — once added, they can be attached to any season.
            </p>
        </header>

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <TeamFormFields :form="form" />

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">Add team</Button>
                <Button type="button" variant="ghost" as-child>
                    <Link :href="index().url">Cancel</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
