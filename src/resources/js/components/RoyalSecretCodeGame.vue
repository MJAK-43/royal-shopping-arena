<script setup lang="ts">
import { Check, LockKeyhole, RotateCcw } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
export type SecretImage = { id: string; src: string; label: string };
export type SecretCodeState = { submitted_order: string[]; correct_positions: number[]; correct_count: number; attempts: number; completed: boolean };
export type SecretProgress = {
    team: { id: number; name: string; color: string };
    correct_count: number;
    completed: boolean;
    elapsed_ms: number | null;
};
const props = defineProps<{
    images: SecretImage[];
    state?: SecretCodeState | null;
    progress: SecretProgress[];
    remainingSeconds?: number | null;
    disabled?: boolean;
    demoSecret?: string[];
    /** The name shown for a team: its player's name rather than "Équipe N". */
    teamLabel?: (team: { id: number; name: string }) => string;
}>();
const emit = defineEmits<{ submit: [order: string[]] }>();
const slots = ref<(string | null)[]>([null, null, null, null, null]);
const locked = computed(() => new Set(props.state?.correct_positions ?? []));
const available = computed(() => props.images.filter((image) => !slots.value.includes(image.id)));
const image = (id: string | null) => props.images.find((entry) => entry.id === id);
const sync = () => {
    const next: (string | null)[] = [null, null, null, null, null];
    (props.state?.correct_positions ?? []).forEach((position) => {
        next[position] = props.state?.submitted_order[position] ?? null;
    });
    slots.value = next;
};
watch(() => props.state, sync, { deep: true, immediate: true });
const place = (id: string) => {
    const position = slots.value.findIndex((value, index) => !value && !locked.value.has(index));
    if (position >= 0) slots.value[position] = id;
};
const remove = (index: number) => {
    if (!locked.value.has(index)) slots.value[index] = null;
};
const validate = () => {
    if (slots.value.some((value) => !value)) return;
    if (props.demoSecret) {
        emit('submit', slots.value as string[]);
        return;
    }
    emit('submit', slots.value as string[]);
};
</script>

<template>
    <section class="secret">
        <header>
            <div>
                <span>DÉFI DE DÉDUCTION</span>
                <h3>Code Secret Royal</h3>
                <p>Retrouvez les cinq photographies dans leur position exacte.</p>
            </div>
            <div class="time">
                <small>TEMPS RESTANT</small
                ><strong
                    >{{
                        Math.floor((remainingSeconds ?? 180) / 60)
                            .toString()
                            .padStart(2, '0')
                    }}:{{
                        Math.floor((remainingSeconds ?? 180) % 60)
                            .toString()
                            .padStart(2, '0')
                    }}</strong
                >
            </div>
        </header>
        <div class="progress">
            <article v-for="entry in progress" :key="entry.team.id">
                <i :style="{ backgroundColor: entry.team.color }" /><strong>{{ teamLabel?.(entry.team) ?? entry.team.name }}</strong
                ><span>{{ entry.correct_count }}/5</span><Check v-if="entry.completed" />
            </article>
        </div>
        <div v-if="!disabled" class="board">
            <p><LockKeyhole /> Les positions exactes restent verrouillées après chaque validation.</p>
            <div class="slots">
                <button v-for="(id, index) in slots" :key="index" type="button" :class="{ locked: locked.has(index) }" @click="remove(index)">
                    <img v-if="id" :src="image(id)?.src" :alt="image(id)?.label" /><span v-else>?</span><small>Position {{ index + 1 }}</small
                    ><LockKeyhole v-if="locked.has(index)" />
                </button>
            </div>
            <h4>Images disponibles</h4>
            <div class="reserve">
                <button v-for="entry in available" :key="entry.id" type="button" @click="place(entry.id)">
                    <img :src="entry.src" :alt="entry.label" /><span>{{ entry.label }}</span>
                </button>
            </div>
            <div class="actions">
                <button type="button" class="royal-button royal-button--ghost" @click="sync"><RotateCcw />Replacer</button
                ><button type="button" class="royal-button royal-button--gold" :disabled="slots.some((value) => !value)" @click="validate">
                    <Check />Valider la combinaison
                </button>
            </div>
            <p class="feedback">
                {{
                    state?.completed
                        ? 'Code déchiffré !'
                        : state
                          ? state.correct_count + ' position(s) verrouillée(s) · ' + state.attempts + ' tentative(s)'
                          : 'Aucune tentative'
                }}
            </p>
        </div>
        <p v-else class="public">Écran public : les progressions sont visibles, mais la combinaison reste secrète.</p>
    </section>
</template>

<style scoped>
.secret {
    min-width: 0;
    border: 1px solid #fcd34d33;
    border-radius: 26px;
    padding: clamp(18px, 3vw, 30px);
    background: linear-gradient(145deg, #241039, #12071f);
}
header {
    display: flex;
    justify-content: space-between;
    gap: 20px;
}
header span {
    color: #fcd34d;
    font-size: 0.75rem;
    font-weight: 900;
    letter-spacing: 0.15em;
}
h3 {
    margin: 0.25rem 0;
    font-size: clamp(2rem, 5vw, 3.2rem);
    font-weight: 950;
}
header p,
.public {
    color: #c4b5fd;
}
.time {
    text-align: center;
    padding: 10px 18px;
    border-radius: 16px;
    background: #ffffff0f;
}
.time small,
.time strong {
    display: block;
}
.time strong {
    font-size: 2rem;
    color: #fde68a;
}
.progress {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 160px), 1fr));
    gap: 8px;
    margin: 20px 0;
}
.progress strong {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.progress article {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px;
    border-radius: 12px;
    background: #ffffff0d;
}
.progress i {
    width: 9px;
    height: 9px;
    border-radius: 50%;
}
.progress span {
    margin-left: auto;
    color: #fde68a;
    font-weight: 900;
}
.board {
    padding: 18px;
    border-radius: 20px;
    background: #ffffff0b;
}
.board > p:first-child {
    display: flex;
    gap: 8px;
    align-items: center;
    color: #ddd6fe;
}
.slots,
.reserve {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 8px;
    margin-top: 15px;
}
.slots button,
.reserve button {
    position: relative;
    min-height: 130px;
    overflow: hidden;
    border: 1px solid #ffffff24;
    border-radius: 15px;
    background: #3a2250;
}
.slots button.locked {
    border-color: #fcd34d;
    box-shadow: 0 0 22px #fcd34d33;
}
.slots img,
.reserve img {
    width: 100%;
    height: 90px;
    object-fit: cover;
}
.slots span {
    font-size: 2rem;
    color: #a78bfa;
}
.slots small,
.reserve span {
    display: block;
    padding: 5px;
    font-size: 0.72rem;
    color: #ddd6fe;
}
.slots svg {
    position: absolute;
    top: 7px;
    right: 7px;
    color: #fde68a;
}
.board h4 {
    margin-top: 18px;
    color: #fde68a;
}
.actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 18px;
}
.actions button {
    display: flex;
    align-items: center;
    gap: 7px;
}
.feedback {
    text-align: center;
    margin-top: 12px;
    color: #fde68a;
}
.public {
    text-align: center;
    padding: 24px;
}
@media (max-width: 640px) {
    header {
        flex-direction: column;
        gap: 12px;
    }
    .time {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .time strong {
        font-size: 1.6rem;
    }
    .board {
        padding: 10px;
    }
    /* The five positions stay on one row, the images to place on three. */
    .slots {
        gap: 4px;
    }
    .reserve {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .slots button,
    .reserve button {
        min-height: 0;
        border-radius: 10px;
    }
    .slots img {
        height: 52px;
    }
    .reserve img {
        height: 70px;
    }
    .slots span {
        display: block;
        padding: 10px 0;
        font-size: 1.4rem;
    }
    .slots small {
        padding: 3px 2px;
        font-size: 0.6rem;
    }
    .slots svg {
        top: 3px;
        right: 3px;
        width: 14px;
        height: 14px;
    }
    .actions {
        flex-direction: column;
    }
}
</style>
