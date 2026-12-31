<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import TeamBadge from '@/components/TeamBadge.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { destroy, index as playersIndex, store, update } from '@/routes/players';
import { index as teamsIndex, show as teamShow } from '@/routes/teams';
import type { BreadcrumbItem } from '@/types';

interface TeamSummary {
    id: number;
    name: string;
    acronym: string;
    primary_colour: string | null;
    secondary_colour: string | null;
    logo_url: string | null;
}

interface PositionOption {
    value: string;
    label: string;
}

interface Player {
    id: number;
    first_name: string;
    last_name: string;
    full_name: string;
    shirt_number: number | null;
    position: string | null;
    position_label: string | null;
    date_of_birth: string | null;
    /** Credited in a match timeline, so removing them would strip that event's attribution. */
    locked: boolean;
}

const props = defineProps<{
    team: TeamSummary;
    players: Player[];
    positions: PositionOption[];
}>();

const pageBreadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Teams', href: teamsIndex().url },
    { title: props.team.name, href: teamShow(props.team.id).url },
    { title: 'Squad', href: playersIndex(props.team.id).url },
]);

const addForm = useForm({
    first_name: '',
    last_name: '',
    shirt_number: null as number | null,
    position: null as string | null,
    date_of_birth: null as string | null,
});

function addPlayer() {
    addForm.post(store(props.team.id).url, {
        preserveScroll: true,
        onSuccess: () => addForm.reset(),
    });
}

const editingId = ref<number | null>(null);

const editForm = useForm({
    first_name: '',
    last_name: '',
    shirt_number: null as number | null,
    position: null as string | null,
    date_of_birth: null as string | null,
});

function startEditing(player: Player) {
    editingId.value = player.id;
    editForm.clearErrors();
    editForm.first_name = player.first_name;
    editForm.last_name = player.last_name;
    editForm.shirt_number = player.shirt_number;
    editForm.position = player.position;
    editForm.date_of_birth = player.date_of_birth;
}

function cancelEditing() {
    editingId.value = null;
    editForm.clearErrors();
}

function savePlayer(player: Player) {
    editForm.put(update([props.team.id, player.id]).url, {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
}

function removePlayer(player: Player) {
    if (!confirm(`Remove ${player.full_name} from the ${props.team.name} squad?`)) {
        return;
    }

    router.delete(destroy([props.team.id, player.id]).url, { preserveScroll: true });
}

const selectClass = 'h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-sm';
</script>

<template>
    <Head :title="`${team.name} squad`" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 sm:p-6">
        <Breadcrumbs :breadcrumbs="pageBreadcrumbs" />

        <header>
            <div class="flex items-center gap-2">
                <TeamBadge
                    :acronym="team.acronym"
                    :primary-colour="team.primary_colour"
                    :secondary-colour="team.secondary_colour"
                    :logo-url="team.logo_url"
                />
                <h1 class="text-2xl font-semibold tracking-tight">Squad</h1>
            </div>
            <p class="mt-1 text-sm text-muted-foreground">
                Players here fill the goal-scorer, assist and substitution pickers when you run this team's matches.
            </p>
        </header>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Add a player</CardTitle>
                <CardDescription>Only a name is required — the rest can follow later.</CardDescription>
            </CardHeader>
            <CardContent>
                <form class="flex flex-col gap-4" @submit.prevent="addPlayer">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="first_name">First name</Label>
                            <Input id="first_name" v-model="addForm.first_name" required placeholder="Marcus" />
                            <InputError :message="addForm.errors.first_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="last_name">Last name</Label>
                            <Input id="last_name" v-model="addForm.last_name" required placeholder="Rashford" />
                            <InputError :message="addForm.errors.last_name" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="shirt_number">Shirt number</Label>
                            <Input id="shirt_number" v-model.number="addForm.shirt_number" type="number" min="1" max="99" placeholder="10" />
                            <InputError :message="addForm.errors.shirt_number" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="position">Position</Label>
                            <select id="position" v-model="addForm.position" :class="selectClass">
                                <option :value="null">—</option>
                                <option v-for="option in positions" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                            <InputError :message="addForm.errors.position" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="date_of_birth">Date of birth</Label>
                            <Input id="date_of_birth" v-model="addForm.date_of_birth" type="date" />
                            <InputError :message="addForm.errors.date_of_birth" />
                        </div>
                    </div>

                    <div>
                        <Button type="submit" :disabled="addForm.processing">Add player</Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-base">Squad list</CardTitle>
                <CardDescription>
                    {{ players.length }} player{{ players.length === 1 ? '' : 's' }}
                    <span v-if="players.length === 0">— nobody in the squad yet, so this team's match pickers stay empty.</span>
                </CardDescription>
            </CardHeader>
            <CardContent v-if="players.length > 0">
                <ul class="divide-y rounded-md border">
                    <li v-for="player in players" :key="player.id" class="px-3 py-2 text-sm">
                        <div v-if="editingId === player.id" class="flex flex-col gap-3 py-1">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="grid gap-1.5">
                                    <Label :for="`edit-first-${player.id}`" class="text-xs">First name</Label>
                                    <Input :id="`edit-first-${player.id}`" v-model="editForm.first_name" required />
                                    <InputError :message="editForm.errors.first_name" />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`edit-last-${player.id}`" class="text-xs">Last name</Label>
                                    <Input :id="`edit-last-${player.id}`" v-model="editForm.last_name" required />
                                    <InputError :message="editForm.errors.last_name" />
                                </div>
                            </div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div class="grid gap-1.5">
                                    <Label :for="`edit-number-${player.id}`" class="text-xs">Shirt number</Label>
                                    <Input :id="`edit-number-${player.id}`" v-model.number="editForm.shirt_number" type="number" min="1" max="99" />
                                    <InputError :message="editForm.errors.shirt_number" />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`edit-position-${player.id}`" class="text-xs">Position</Label>
                                    <select :id="`edit-position-${player.id}`" v-model="editForm.position" :class="selectClass">
                                        <option :value="null">—</option>
                                        <option v-for="option in positions" :key="option.value" :value="option.value">{{ option.label }}</option>
                                    </select>
                                    <InputError :message="editForm.errors.position" />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`edit-dob-${player.id}`" class="text-xs">Date of birth</Label>
                                    <Input :id="`edit-dob-${player.id}`" v-model="editForm.date_of_birth" type="date" />
                                    <InputError :message="editForm.errors.date_of_birth" />
                                </div>
                            </div>
                            <div class="flex gap-2">
                                <Button size="sm" :disabled="editForm.processing" @click="savePlayer(player)">Save</Button>
                                <Button size="sm" variant="ghost" @click="cancelEditing">Cancel</Button>
                            </div>
                        </div>

                        <div v-else class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="w-8 shrink-0 text-right font-mono tabular-nums text-muted-foreground">
                                    {{ player.shirt_number ?? '—' }}
                                </span>
                                <span class="truncate font-medium">{{ player.full_name }}</span>
                                <span v-if="player.position_label" class="shrink-0 text-xs text-muted-foreground">
                                    {{ player.position_label }}
                                </span>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <Button size="sm" variant="ghost" @click="startEditing(player)">Edit</Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    class="text-destructive hover:text-destructive"
                                    :disabled="player.locked"
                                    :title="player.locked ? 'Appears in a match timeline' : undefined"
                                    @click="removePlayer(player)"
                                >
                                    Remove
                                </Button>
                            </div>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <div>
            <Button variant="ghost" as-child>
                <Link :href="teamShow(team.id).url">Back to {{ team.name }}</Link>
            </Button>
        </div>
    </div>
</template>
