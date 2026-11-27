<script setup lang="ts">
import { computed } from 'vue';
import { Crosshair, Delete, Eye, Gauge, KeyRound, Zap } from 'lucide-vue-next';

const props = defineProps<{
    modelValue: string | number;
    mechanic: string;
    inputType: 'choice' | 'number' | 'text';
    question: { prompt: string; options: string[] | null; metadata?: { image?: string; min?: number; max?: number } | null };
    coverImage?: string | null;
    disabled?: boolean;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string | number]; submit: [] }>();
const image = computed(() => props.question.metadata?.image ?? props.coverImage ?? null);
const isSlider = computed(() => ['price-slider', 'range-slider'].includes(props.mechanic));
const isCodePad = computed(() => props.mechanic === 'code-pad');
const rangeMin = computed(() => props.question.metadata?.min ?? 0);
const rangeMax = computed(() => props.question.metadata?.max ?? (props.mechanic === 'price-slider' ? 600 : 1000));
const appendCode = (digit: string) => emit('update:modelValue', `${props.modelValue ?? ''}${digit}`.slice(0, 8));
const removeCode = () => emit('update:modelValue', String(props.modelValue ?? '').slice(0, -1));
</script>

<template>
    <div class="space-y-5">
        <div
            v-if="image && ['memory-flash', 'photo-observation', 'price-slider', 'image-puzzle', 'map-capture'].includes(mechanic)"
            class="relative overflow-hidden rounded-3xl border border-white/10 bg-black/20"
        >
            <img :src="image" :alt="question.prompt" class="h-52 w-full object-cover sm:h-72" />
            <div
                class="absolute inset-x-0 bottom-0 flex items-center gap-2 bg-gradient-to-t from-black/90 to-transparent p-5 pt-12 text-sm font-black uppercase tracking-wider text-white"
            >
                <Eye v-if="mechanic.includes('observation') || mechanic.includes('memory')" class="h-5 w-5 text-cyan-300" />
                <Gauge v-else class="h-5 w-5 text-amber-300" /> Défi visuel
            </div>
        </div>

        <div v-if="isSlider" class="rounded-3xl border border-amber-300/20 bg-amber-300/[0.07] p-5 sm:p-7">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-bold text-violet-100/65">{{ rangeMin }}</span
                ><strong class="text-4xl text-amber-200">{{ modelValue || rangeMin }}{{ mechanic === 'price-slider' ? ' €' : '' }}</strong
                ><span class="font-bold text-violet-100/65">{{ rangeMax }}</span>
            </div>
            <input
                :value="modelValue || rangeMin"
                type="range"
                :min="rangeMin"
                :max="rangeMax"
                class="h-3 w-full cursor-pointer accent-amber-300"
                :disabled="disabled"
                @input="emit('update:modelValue', Number(($event.target as HTMLInputElement).value))"
            />
        </div>

        <div v-else-if="isCodePad" class="mx-auto max-w-sm rounded-3xl border border-cyan-300/20 bg-slate-950/70 p-5">
            <div
                class="mb-4 flex min-h-16 items-center justify-center rounded-2xl bg-cyan-300/10 font-mono text-3xl font-black tracking-[0.3em] text-cyan-200"
            >
                <KeyRound class="mr-3 h-6 w-6" />{{ modelValue || '—' }}
            </div>
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="digit in ['1', '2', '3', '4', '5', '6', '7', '8', '9']"
                    :key="digit"
                    type="button"
                    class="rounded-xl bg-white/10 p-4 text-xl font-black hover:bg-cyan-300/20"
                    :disabled="disabled"
                    @click="appendCode(digit)"
                >
                    {{ digit }}
                </button>
                <button type="button" class="rounded-xl bg-white/10 p-4" :disabled="disabled" @click="removeCode">
                    <Delete class="mx-auto h-5 w-5" />
                </button>
                <button type="button" class="rounded-xl bg-white/10 p-4 text-xl font-black" :disabled="disabled" @click="appendCode('0')">0</button>
                <button
                    type="button"
                    class="rounded-xl bg-amber-300 p-4 font-black text-violet-950"
                    :disabled="disabled || !modelValue"
                    @click="emit('submit')"
                >
                    OK
                </button>
            </div>
        </div>

        <div
            v-else-if="question.options?.length"
            class="grid gap-3 sm:grid-cols-2"
            :class="mechanic === 'speed-tap' || mechanic === 'target-rush' ? 'sm:grid-cols-4' : ''"
        >
            <button
                v-for="(option, index) in question.options"
                :key="`${option}-${index}`"
                type="button"
                class="group relative overflow-hidden rounded-2xl border p-4 text-left font-black transition hover:-translate-y-1"
                :class="
                    modelValue === option
                        ? 'border-amber-300 bg-amber-300/20 text-amber-100'
                        : 'border-white/10 bg-white/[0.06] hover:border-violet-300/50'
                "
                :disabled="disabled"
                @click="emit('update:modelValue', option)"
            >
                <Zap v-if="mechanic === 'speed-tap' || mechanic === 'color-rush'" class="mb-3 h-6 w-6 text-amber-300" />
                <Crosshair v-else-if="mechanic === 'target-rush'" class="mb-3 h-6 w-6 text-rose-300" />
                <span class="text-lg">{{ option }}</span>
            </button>
        </div>

        <input
            v-else
            :value="modelValue"
            :type="inputType === 'number' ? 'number' : 'text'"
            class="w-full rounded-2xl border border-white/10 bg-black/20 px-5 py-4 text-xl font-bold outline-none focus:border-amber-300"
            placeholder="Votre réponse"
            :disabled="disabled"
            autocomplete="off"
            @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
            @keyup.enter="emit('submit')"
        />
    </div>
</template>
