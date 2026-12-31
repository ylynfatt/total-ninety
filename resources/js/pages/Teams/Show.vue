<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import TeamBadge from '@/components/TeamBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { show as leagueShow } from '@/routes/leagues';
import { show as seasonShow } from '@/routes/seasons';
import { index as squadIndex } from '@/routes/players';
import { claim, destroy, edit, index } from '@/routes/teams';
import type { BreadcrumbItem } from '@/types';

interface LeagueSummary {
    id: number;
    name: string;
    slug: string;
}

interface SeasonEntry {
    id: number;
    name: string;
    league: LeagueSummary;
}

interface SquadMember {
    id: number;
    full_name: string;
    shirt_number: number | null;
    position_label: string | null;
}

interface Team {
    id: number;
    name: string;
    acronym: string;
    primary_colour: string | null;
    secondary_colour: string | null;
    logo_url: string | null;
    home_ground: string | null;
    year_founded: number;
    city: string | null;
    country: string | null;
    manager: string | null;
    website: string | null;
    seasons: SeasonEntry[];
}

const props = defineProps<{
    team: Team;
    players: SquadMember[];
    /** Only sent to someone who could take the team over. */
    owner_name: string | null;
    can: {
        claim: boolean;
        update: boolean;
        delete: boolean;
    };
}>();

function claimTeam() {
    const warning = props.owner_name
        ? `Take "${props.team.name}" over from ${props.owner_name}? They will no longer be able to edit it.`
        : `Take ownership of "${props.team.name}"? Nobody owns it, so nobody can currently edit it.`;

    if (!confirm(warning)) {
        return;
    }

    router.post(claim(props.team.id).url, {}, { preserveScroll: true });
}

const location = computed(() => [props.team.city, props.team.country].filter(Boolean).join(', '));

/** Shown next to the link so it reads as the club's site, not a bare URL. */
const websiteHost = computed(() => {
    if (!props.team.website) {
        return null;
    }

    try {
        return new URL(props.team.website).host.replace(/^www\./, '');
    } catch {
        return props.team.website;
    }
});

const pageBreadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Teams', href: index().url },
    { title: props.team.name, href: '#' },
]);

function deleteTeam() {
    if (!confirm(`Delete team "${props.team.name}"? This cannot be undone.`)) {
        return;
    }

    router.delete(destroy(props.team.id).url);
}
</script>

<template>
    <Head :title="team.name" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
        <Breadcrumbs :breadcrumbs="pageBreadcrumbs" />

        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <TeamBadge
                        :acronym="team.acronym"
                        :primary-colour="team.primary_colour"
                        :secondary-colour="team.secondary_colour"
                        :logo-url="team.logo_url"
                        size="lg"
                    />
                    <h1 class="text-2xl font-semibold tracking-tight">{{ team.name }}</h1>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    Founded {{ team.year_founded }}<span v-if="team.home_ground"> · {{ team.home_ground }}</span><span
                        v-if="location"
                    >
                        · {{ location }}</span
                    >
                </p>
                <p v-if="team.manager || websiteHost" class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                    <span v-if="team.manager">Managed by {{ team.manager }}</span>
                    <span v-if="team.manager && websiteHost" aria-hidden="true">·</span>
                    <a
                        v-if="websiteHost"
                        :href="team.website!"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="underline underline-offset-4 hover:text-foreground"
                    >
                        {{ websiteHost }}
                    </a>
                </p>
            </div>
            <div class="flex gap-2">
                <Button v-if="can.claim" variant="outline" @click="claimTeam">
                    {{ owner_name ? 'Take ownership' : 'Claim team' }}
                </Button>
                <Button v-if="can.update" variant="outline" as-child>
                    <Link :href="squadIndex(team.id).url">Manage squad</Link>
                </Button>
                <Button v-if="can.update" variant="outline" as-child>
                    <Link :href="edit(team.id).url">Edit</Link>
                </Button>
                <Button v-if="can.delete" variant="destructive" @click="deleteTeam">Delete</Button>
            </div>
        </header>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Squad</CardTitle>
                <CardDescription>
                    {{ players.length }} player{{ players.length === 1 ? '' : 's' }}
                    <span v-if="players.length === 0">— no squad yet, so match events can't be credited to anyone.</span>
                </CardDescription>
            </CardHeader>
            <CardContent v-if="players.length > 0">
                <ul class="divide-y rounded-md border">
                    <li v-for="player in players" :key="player.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                        <span class="w-8 shrink-0 text-right font-mono tabular-nums text-muted-foreground">
                            {{ player.shirt_number ?? '—' }}
                        </span>
                        <span class="truncate font-medium">{{ player.full_name }}</span>
                        <span v-if="player.position_label" class="ml-auto shrink-0 text-xs text-muted-foreground">
                            {{ player.position_label }}
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Seasons</CardTitle>
                <CardDescription>
                    {{ team.seasons.length }} season{{ team.seasons.length === 1 ? '' : 's' }}
                    <span v-if="team.seasons.length === 0">— this team isn't attached to any season yet.</span>
                </CardDescription>
            </CardHeader>
            <CardContent v-if="team.seasons.length > 0">
                <ul class="divide-y rounded-md border">
                    <li v-for="season in team.seasons" :key="season.id" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                        <Link :href="seasonShow([season.league.slug, season.id]).url" class="font-medium hover:underline">
                            {{ season.name }}
                        </Link>
                        <Link :href="leagueShow(season.league.slug).url" class="text-muted-foreground hover:underline">
                            {{ season.league.name }}
                        </Link>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
