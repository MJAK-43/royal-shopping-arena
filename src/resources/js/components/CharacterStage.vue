<script setup lang="ts">
import GameCharacter, { type CharacterMood } from '@/components/GameCharacter.vue';

export type StageCharacter = {
    id: number;
    name: string;
    avatar: string | null;
    color: string;
    mood: CharacterMood;
    emote: string | null;
    moodKey: number;
};

/** The main screen's stage: every team's character, side by side, reacting live to the game. */
defineProps<{ characters: StageCharacter[]; characterStyle: string }>();
</script>

<template>
    <section class="character-stage royal-glass relative mt-5 overflow-hidden px-3 pb-3 pt-1" aria-label="Les personnages des équipes">
        <div class="flex flex-wrap items-end justify-center gap-x-2 gap-y-1 sm:gap-x-6">
            <GameCharacter
                v-for="(character, index) in characters"
                :key="character.id"
                :avatar="character.avatar"
                :color="character.color"
                :name="character.name"
                :mood="character.mood"
                :emote="character.emote"
                :mood-key="character.moodKey"
                :character-style="characterStyle"
                :flip="index >= characters.length / 2"
                :size="characters.length > 6 ? 'sm' : 'md'"
            />
        </div>
    </section>
</template>

<style scoped>
.character-stage {
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.03), rgba(0, 0, 0, 0.18));
}
.character-stage::after {
    position: absolute;
    right: 8%;
    bottom: 10px;
    left: 8%;
    height: 2px;
    border-radius: 999px;
    background: linear-gradient(90deg, transparent, rgba(253, 230, 138, 0.35), transparent);
    content: '';
}
</style>
