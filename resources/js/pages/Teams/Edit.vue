<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import TeamFormFields from '@/components/TeamFormFields.vue';
import { Button } from '@/components/ui/button';
import { index, show as teamShow, update } from '@/routes/teams';
import type { BreadcrumbItem } from '@/types';

interface Team {
    id: number;
    name: string;
    acronym: string;
    home_ground: string | null;
    year_founded: number;
    city: string | null;
    country: string | null;
    manager: string | null;
    website: string | null;
    primary_colour: string | null;
    secondary_colour: string | null;
    logo_url: string | null;
}

const props = defineProps<{
    team: Team;
}>();

const form = useForm({
    name: props.team.name,
    acronym: props.team.acronym,
    year_founded: props.team.year_founded,
    home_ground: props.team.home_ground ?? '',
    city: props.team.city ?? '',
    country: props.team.country ?? '',
    manager: props.team.manager ?? '',
    website: props.team.website ?? '',
    primary_colour: props.team.primary_colour,
    secondary_colour: props.team.secondary_colour,
    logo: null as File | null,
    remove_logo: false,
});

const pageBreadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Teams', href: index().url },
    { title: props.team.name, href: teamShow(props.team.id).url },
    { title: 'Edit', href: '#' },
]);

function submit() {
    // A multipart body can't be sent over PUT, so the update is posted with
    // the method spoofed — the route is unchanged.
    form
        .transform((data) => ({ ...data, _method: 'put' }))
        .post(update(props.team.id).url, { forceFormData: true });
}
</script>

<template>
    <Head :title="`Edit ${team.name}`" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 sm:p-6">
        <Breadcrumbs :breadcrumbs="pageBreadcrumbs" />

        <header>
            <h1 class="text-2xl font-semibold tracking-tight">Edit team</h1>
        </header>

        <form class="flex flex-col gap-5" @submit.prevent="submit">
            <TeamFormFields :form="form" :current-logo-url="team.logo_url" />

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">Save changes</Button>
                <Button type="button" variant="ghost" as-child>
                    <Link :href="teamShow(team.id).url">Cancel</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
