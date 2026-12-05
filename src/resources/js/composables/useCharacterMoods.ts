import { reactive } from 'vue';
import type { CharacterMood } from '@/components/GameCharacter.vue';

type Moment = { mood: CharacterMood; emote: string | null; key: number };

/**
 * The passing moods of the teams' characters: a victory, a card played or suffered, an emote… Each one lasts a
 * few seconds, then the character goes back to its lasting mood (idle, eliminated, winner).
 */
export function useCharacterMoods() {
    const moments = reactive<Record<number, Moment>>({});
    const timers = new Map<number, ReturnType<typeof setTimeout>>();
    let counter = 0;

    const play = (teamId: number | null | undefined, mood: CharacterMood, milliseconds = 2800, emote: string | null = null) => {
        if (!teamId) return;
        moments[teamId] = { mood, emote, key: ++counter };
        clearTimeout(timers.get(teamId));
        timers.set(
            teamId,
            setTimeout(() => {
                delete moments[teamId];
                timers.delete(teamId);
            }, milliseconds),
        );
    };

    /** The mood to show: the passing moment if there is one, else the lasting mood. */
    const moodOf = (teamId: number, lasting: CharacterMood = 'idle'): Moment =>
        moments[teamId] ?? { mood: lasting, emote: null, key: lasting === 'idle' ? 0 : -1 };

    const stop = () => timers.forEach((timer) => clearTimeout(timer));

    return { play, moodOf, stop };
}
