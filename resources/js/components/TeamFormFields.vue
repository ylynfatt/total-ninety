<script setup lang="ts">
import { computed, ref } from 'vue';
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
    logo: File | null;
    remove_logo?: boolean;
}

/**
 * Shared by the add and edit pages so the two forms can't drift apart. The
 * Inertia form object is reactive, so binding straight to it is safe.
 */
const props = withDefaults(
    defineProps<{
        form: TeamFormValues & { errors: Partial<Record<keyof TeamFormValues, string>> };
        /** The crest already on file, so editing can show it before anything new is picked. */
        currentLogoUrl?: string | null;
    }>(),
    { currentLogoUrl: null },
);

const logoInput = ref<HTMLInputElement | null>(null);
const pickedLogoUrl = ref<string | null>(null);

/** Preview the new pick if there is one, else whatever is already stored. */
const logoPreview = computed(() => pickedLogoUrl.value ?? (props.form.remove_logo ? null : props.currentLogoUrl));

function pickLogo(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    if (pickedLogoUrl.value) {
        URL.revokeObjectURL(pickedLogoUrl.value);
    }

    props.form.logo = file;
    pickedLogoUrl.value = file ? URL.createObjectURL(file) : null;

    // Picking a replacement overrides a pending removal.
    if (file && props.form.remove_logo !== undefined) {
        props.form.remove_logo = false;
    }
}

function clearLogo() {
    if (pickedLogoUrl.value) {
        URL.revokeObjectURL(pickedLogoUrl.value);
        pickedLogoUrl.value = null;
    }

    props.form.logo = null;

    if (logoInput.value) {
        logoInput.value.value = '';
    }

    // On the edit form this also marks the stored crest for removal.
    if (props.form.remove_logo !== undefined) {
        props.form.remove_logo = true;
    }
}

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
            <legend class="text-sm font-medium">Logo (optional)</legend>
            <p class="-mt-1 text-xs text-muted-foreground">PNG, JPEG or WebP · up to 1 MB and 1024×1024. Shown in place of the acronym badge.</p>

            <div class="flex items-center gap-3">
                <div
                    class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-md border border-dashed border-input bg-muted/30"
                >
                    <img v-if="logoPreview" :src="logoPreview" alt="Logo preview" class="size-full object-contain" />
                    <span v-else class="text-[10px] text-muted-foreground">None</span>
                </div>

                <div class="flex flex-col gap-2">
                    <input
                        id="logo"
                        ref="logoInput"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="block text-sm text-muted-foreground file:mr-3 file:rounded-md file:border file:border-input file:bg-background file:px-3 file:py-1.5 file:text-sm file:text-foreground hover:file:bg-muted"
                        @change="pickLogo"
                    />
                    <Button v-if="logoPreview" type="button" size="sm" variant="ghost" class="self-start" @click="clearLogo">
                        Remove logo
                    </Button>
                </div>
            </div>

            <InputError :message="form.errors.logo" />
        </fieldset>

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
