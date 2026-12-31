<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show as gamecastShow } from '@/routes/games';

interface TeamRef {
    id: number;
    name: string;
    acronym: string;
}

interface BracketGame {
    id: number;
    bracket_position: number;
    home_team: TeamRef | null;
    away_team: TeamRef | null;
    home_placeholder: string | null;
    away_placeholder: string | null;
    home_team_score: number | null;
    away_team_score: number | null;
    status: string;
    winner: 'home' | 'away' | null;
}

interface BracketRound {
    round: number;
    label: string;
    games: BracketGame[];
}

/**
 * A single-elimination stage arrives as one unlabelled section. Double
 * elimination splits into winners, losers and grand final, each numbering its
 * own rounds, so the sections stack vertically and scroll independently.
 */
interface BracketSection {
    bracket: string | null;
    label: string | null;
    rounds: BracketRound[];
}

defineProps<{
    sections: BracketSection[];
    routeArgs: { league: string; season: number; stage: number };
}>();
</script>

<template>
    <div class="flex flex-col gap-8">
        <section v-for="(section, index) in sections" :key="section.bracket ?? index" class="flex flex-col gap-3">
            <h2 v-if="section.label" class="text-sm font-semibold text-foreground">
                {{ section.label }}
            </h2>

            <div class="overflow-x-auto pb-2">
                <div class="flex min-w-max gap-6">
                    <div v-for="round in section.rounds" :key="round.round" class="flex min-w-[200px] flex-1 flex-col">
                        <h3 class="mb-3 text-center text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            {{ round.label }}
                        </h3>

                        <div class="flex flex-1 flex-col justify-around gap-3">
                            <Link
                                v-for="game in round.games"
                                :key="game.id"
                                :href="gamecastShow({ ...routeArgs, game: game.id }).url"
                                class="block rounded-md border bg-card shadow-sm transition-colors hover:border-foreground/30"
                            >
                                <div
                                    class="flex items-center justify-between gap-2 border-b px-3 py-1.5 text-sm"
                                    :class="game.winner === 'home' ? 'font-semibold' : 'text-muted-foreground'"
                                >
                                    <span
                                        class="truncate"
                                        :class="{ 'italic opacity-70': !game.home_team && game.home_placeholder }"
                                        :title="game.home_team?.name ?? game.home_placeholder ?? undefined"
                                    >
                                        {{ game.home_team?.name ?? game.home_placeholder ?? 'TBD' }}
                                    </span>
                                    <span class="tabular-nums">{{ game.home_team_score ?? '–' }}</span>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-2 px-3 py-1.5 text-sm"
                                    :class="game.winner === 'away' ? 'font-semibold' : 'text-muted-foreground'"
                                >
                                    <span
                                        class="truncate"
                                        :class="{ 'italic opacity-70': !game.away_team && game.away_placeholder }"
                                        :title="game.away_team?.name ?? game.away_placeholder ?? undefined"
                                    >
                                        {{ game.away_team?.name ?? game.away_placeholder ?? 'TBD' }}
                                    </span>
                                    <span class="tabular-nums">{{ game.away_team_score ?? '–' }}</span>
                                </div>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
