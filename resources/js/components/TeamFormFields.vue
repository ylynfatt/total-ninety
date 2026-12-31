<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export interface TeamFormValues {
    name: string;
    acronym: string;
    year_founded: number;
    home_ground: string;
    city: string;
    country: string;
    manager: string;
    website: string;
    primary_colour: string | null;
    secondary_colour: string | null;
}

/**
 * Shared by the add and edit pages so the two forms can't drift apart. The
 * Inertia form object is reactive, so binding straight to it is safe.
 */
const props = defineProps<{
    form: TeamFormValues & { errors: Partial<Record<keyof TeamFormValues, string>> };
}>();

/** A colour input has no empty state of its own, so a club with no kit colour on file starts from a neutral. */
const FALLBACK_SWATCH = '#1F2937';

function setColour(field: 'primary_colour' | 'secondary_colour', value: string) {
    props.form[field] = value.toUpperCase();
}
</script>

<template>
    <div class="flex flex-col gap-5">
        <div class="grid gap-2">
            <Label for="name">Name</Label>
            <Input id="name" v-model="form.name" required autofocus placeholder="Manchester United" />
            <InputError :message="form.errors.name" />
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
            <div class="grid gap-2 sm:col-span-1">
                <Label for="acronym">Acronym</Label>
                <Input id="acronym" v-model="form.acronym" required maxlength="3" class="font-mono uppercase" placeholder="MUN" />
                <p class="text-xs text-muted-foreground">3 letters · auto-uppercased</p>
                <InputError :message="form.errors.acronym" />
            </div>

            <div class="grid gap-2 sm:col-span-2">
                <Label for="year_founded">Year founded</Label>
                <Input id="year_founded" v-model="form.year_founded" type="number" min="1800" :max="new Date().getFullYear()" required />
                <InputError :message="form.errors.year_founded" />
            </div>
        </div>

        <div class="grid gap-2">
            <Label for="home_ground">Home ground (optional)</Label>
            <Input id="home_ground" v-model="form.home_ground" placeholder="Old Trafford" />
            <InputError :message="form.errors.home_ground" />
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="city">City (optional)</Label>
                <Input id="city" v-model="form.city" placeholder="Manchester" />
                <InputError :message="form.errors.city" />
            </div>
            <div class="grid gap-2">
                <Label for="country">Country (optional)</Label>
                <Input id="country" v-model="form.country" placeholder="England" />
                <InputError :message="form.errors.country" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="manager">Manager (optional)</Label>
                <Input id="manager" v-model="form.manager" placeholder="Erik ten Hag" />
                <InputError :message="form.errors.manager" />
            </div>
            <div class="grid gap-2">
                <Label for="website">Website (optional)</Label>
                <Input id="website" v-model="form.website" placeholder="manutd.com" />
                <p class="text-xs text-muted-foreground">https:// is added if you leave it off</p>
                <InputError :message="form.errors.website" />
            </div>
        </div>

        <fieldset class="grid gap-3">
            <legend class="text-sm font-medium">Kit colours (optional)</legend>
            <p class="-mt-1 text-xs text-muted-foreground">Used to colour the team's badge across the app.</p>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="primary_colour" class="text-xs font-normal text-muted-foreground">Primary</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="primary_colour"
                            type="color"
                            class="h-9 w-14 cursor-pointer rounded-md border border-input bg-background p-1"
                            :value="form.primary_colour ?? FALLBACK_SWATCH"
                            @input="setColour('primary_colour', ($event.target as HTMLInputElement).value)"
                        />
                        <span class="font-mono text-xs text-muted-foreground">{{ form.primary_colour ?? 'Not set' }}</span>
                        <Button
                            v-if="form.primary_colour"
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="ml-auto"
                            @click="form.primary_colour = null"
                        >
                            Clear
                        </Button>
                    </div>
                    <InputError :message="form.errors.primary_colour" />
                </div>

                <div class="grid gap-2">
                    <Label for="secondary_colour" class="text-xs font-normal text-muted-foreground">Secondary</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="secondary_colour"
                            type="color"
                            class="h-9 w-14 cursor-pointer rounded-md border border-input bg-background p-1"
                            :value="form.secondary_colour ?? FALLBACK_SWATCH"
                            @input="setColour('secondary_colour', ($event.target as HTMLInputElement).value)"
                        />
                        <span class="font-mono text-xs text-muted-foreground">{{ form.secondary_colour ?? 'Not set' }}</span>
                        <Button
                            v-if="form.secondary_colour"
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="ml-auto"
                            @click="form.secondary_colour = null"
                        >
                            Clear
                        </Button>
                    </div>
                    <InputError :message="form.errors.secondary_colour" />
                </div>
            </div>
        </fieldset>
    </div>
</template>
