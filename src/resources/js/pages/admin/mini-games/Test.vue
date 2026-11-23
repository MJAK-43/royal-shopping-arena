<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CheckCircle2, ChevronRight, Crown, RotateCcw, Sparkles, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import LogicPuzzleInteraction, { type LogicPuzzleMetadata } from '@/components/LogicPuzzleInteraction.vue';
import MemoryPairsGame, { type MemoryGameState } from '@/components/MemoryPairsGame.vue';
import MiniGameInteraction from '@/components/MiniGameInteraction.vue';

type Question = {
    id: number;
    prompt: string;
    options: string[] | null;
    correct_answer: string;
    difficulty: number;
    metadata: ({ image?: string; min?: number; max?: number } & LogicPuzzleMetadata) | null;
};

type MiniGame = {
    id: number;
    slug: string;
    name: string;
    input_type: 'choice' | 'text' | 'number';
    mechanic: string;
    gameplay_scope: 'inauguration' | 'liquidation' | 'both' | 'special';
    cover_image: string | null;
    instructions: string;
    active: boolean;
};

const props = defineProps<{ mini_game: MiniGame; questions: Question[] }>();

const currentIndex = ref(0);
const answer = ref<string | number>('');
const revealed = ref(false);
const score = ref(0);
const completed = ref(false);
const memoryResult = ref<MemoryGameState | null>(null);
const memoryRun = ref(0);
const currentQuestion = computed(() => props.questions[currentIndex.value] ?? null);
const normalized = (value: string | number) => String(value).trim().toLocaleLowerCase('fr-FR');
const hasAnswer = computed(() => normalized(answer.value).length > 0);
const isCorrect = computed(() => (currentQuestion.value ? normalized(answer.value) === normalized(currentQuestion.value.correct_answer) : false));

const validate = () => {
    if (!hasAnswer.value || revealed.value) return;
    revealed.value = true;
    if (isCorrect.value) score.value += 1;
};

const next = () => {
    if (!revealed.value) return;
    if (currentIndex.value >= props.questions.length - 1) {
        completed.value = true;
        return;
    }

    currentIndex.value += 1;
    answer.value = '';
    revealed.value = false;
};

const restart = () => {
    currentIndex.value = 0;
    answer.value = '';
    revealed.value = false;
    score.value = 0;
    completed.value = false;
    memoryResult.value = null;
    memoryRun.value += 1;
};

const completeMemory = (state: MemoryGameState) => {
    memoryResult.value = state;
    completed.value = true;
};
</script>

<template>
    <Head :title="`Test · ${mini_game.name}`" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-4xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('dashboard')" class="flex items-center gap-2 font-black tracking-wider text-amber-200">
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <Link :href="route('admin.mini-games.index')" class="royal-button royal-button--ghost">Tous les jeux du système</Link>
            </header>

            <section class="mb-6">
                <p class="text-sm font-black uppercase tracking-[0.2em] text-amber-300">Mode test administrateur</p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">{{ mini_game.name }}</h1>
                <p class="mt-3 text-violet-100/65">{{ mini_game.instructions }}</p>
            </section>

            <div v-if="!questions.length" class="royal-glass p-10 text-center">
                <XCircle class="mx-auto h-12 w-12 text-rose-300" />
                <h2 class="mt-4 text-2xl font-black">Aucune question active</h2>
                <p class="mt-2 text-violet-100/60">Ce mini-jeu ne peut pas encore être testé.</p>
            </div>

            <section v-else-if="completed" class="royal-glass p-8 text-center sm:p-12">
                <Sparkles class="mx-auto h-14 w-14 text-amber-300" />
                <p class="mt-5 text-sm font-black uppercase tracking-widest text-violet-200/60">Test terminé</p>
                <h2 class="mt-2 text-4xl font-black">{{ mini_game.slug === 'visual_memory' ? '8 / 8 paires' : `${score} / ${questions.length}` }}</h2>
                <p v-if="memoryResult" class="mt-3 font-bold text-amber-200">
                    {{ (memoryResult.duration_ms! / 1000).toFixed(1) }} s · {{ memoryResult.error_count }} erreur{{
                        memoryResult.error_count > 1 ? 's' : ''
                    }}
                </p>
                <p class="mt-3 text-violet-100/65">Ce test n’a modifié aucune partie ni aucun score réel.</p>
                <div class="mt-7 flex flex-wrap justify-center gap-3">
                    <button type="button" class="royal-button royal-button--gold" @click="restart"><RotateCcw class="h-4 w-4" /> Recommencer</button>
                    <Link :href="route('admin.mini-games.index')" class="royal-button royal-button--ghost">Choisir un autre jeu</Link>
                </div>
            </section>

            <section v-else-if="currentQuestion" class="royal-glass overflow-hidden">
                <div v-if="mini_game.slug === 'visual_memory'" class="p-4 sm:p-7">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-black uppercase tracking-widest text-amber-300">Manche complète</p>
                            <h2 class="mt-1 text-2xl font-black">Retrouvez les 8 paires</h2>
                        </div>
                        <span class="rounded-full bg-white/5 px-4 py-2 text-sm text-violet-100/60">Photos réelles · classement chronométré</span>
                    </div>
                    <MemoryPairsGame :key="memoryRun" demo @completed="completeMemory" />
                </div>
                <template v-else>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-6 py-4">
                        <p class="font-bold text-violet-100/65">
                            {{ mini_game.slug === 'logic' ? 'Défi' : 'Question' }} {{ currentIndex + 1 }} / {{ questions.length }}
                        </p>
                        <p class="rounded-full bg-amber-300/10 px-3 py-1 font-black text-amber-200">Score {{ score }}</p>
                    </div>
                    <div class="p-6 sm:p-8">
                        <h2 class="text-2xl font-black leading-snug sm:text-3xl">{{ currentQuestion.prompt }}</h2>

                        <div class="mt-7">
                            <LogicPuzzleInteraction
                                v-if="mini_game.slug === 'logic'"
                                v-model="answer"
                                :question="currentQuestion"
                                :disabled="revealed"
                                @submit="validate"
                            />
                            <MiniGameInteraction
                                v-else
                                v-model="answer"
                                :mechanic="mini_game.mechanic"
                                :input-type="mini_game.input_type"
                                :question="currentQuestion"
                                :cover-image="mini_game.cover_image"
                                :disabled="revealed"
                                @submit="validate"
                            />
                        </div>

                        <div
                            v-if="revealed"
                            class="mt-6 rounded-2xl border p-4"
                            :class="isCorrect ? 'border-emerald-300/30 bg-emerald-400/10' : 'border-rose-300/30 bg-rose-400/10'"
                        >
                            <p class="flex items-center gap-2 text-lg font-black" :class="isCorrect ? 'text-emerald-200' : 'text-rose-200'">
                                <CheckCircle2 v-if="isCorrect" class="h-5 w-5" />
                                <XCircle v-else class="h-5 w-5" />
                                {{ isCorrect ? 'Bonne réponse' : 'Réponse incorrecte' }}
                            </p>
                            <p class="mt-2 text-violet-100/75">
                                Bonne réponse : <strong class="text-white">{{ currentQuestion.correct_answer }}</strong>
                            </p>
                        </div>

                        <div class="mt-7 flex justify-end">
                            <button v-if="!revealed" type="button" class="royal-button royal-button--gold" :disabled="!hasAnswer" @click="validate">
                                {{ mini_game.slug === 'logic' ? 'Valider ma solution' : 'Valider la réponse' }}
                            </button>
                            <button v-else type="button" class="royal-button royal-button--gold" @click="next">
                                {{
                                    currentIndex === questions.length - 1
                                        ? 'Voir le résultat'
                                        : mini_game.slug === 'logic'
                                          ? 'Défi suivant'
                                          : 'Question suivante'
                                }}
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </template>
            </section>
        </div>
    </main>
</template>
