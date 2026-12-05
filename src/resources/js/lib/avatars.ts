/** The emoji avatars players choose from, shared by the profile picture and the animated characters. */
export const AVATARS: Record<string, { emoji: string; gradient: string; label: string }> = {
    'crown-fox': { emoji: '🦊', gradient: 'from-amber-400 to-orange-600', label: 'Renard couronné' },
    'royal-lion': { emoji: '🦁', gradient: 'from-yellow-300 to-amber-700', label: 'Lion royal' },
    'star-panda': { emoji: '🐼', gradient: 'from-cyan-300 to-indigo-600', label: 'Panda étoilé' },
    'magic-cat': { emoji: '🐱', gradient: 'from-fuchsia-300 to-violet-700', label: 'Chat magique' },
    'cosmic-wolf': { emoji: '🐺', gradient: 'from-slate-300 to-blue-800', label: 'Loup cosmique' },
    'gold-owl': { emoji: '🦉', gradient: 'from-amber-200 to-yellow-700', label: 'Hibou doré' },
    'neon-bunny': { emoji: '🐰', gradient: 'from-pink-300 to-fuchsia-700', label: 'Lapin néon' },
    'brave-bear': { emoji: '🐻', gradient: 'from-orange-300 to-rose-800', label: 'Ours brave' },
    'ruby-dragon': { emoji: '🐲', gradient: 'from-rose-400 to-red-900', label: 'Dragon rubis' },
    'moon-koala': { emoji: '🐨', gradient: 'from-slate-300 to-violet-700', label: 'Koala lunaire' },
    'spark-tiger': { emoji: '🐯', gradient: 'from-yellow-300 to-red-600', label: 'Tigre étincelle' },
    'velvet-deer': { emoji: '🦌', gradient: 'from-emerald-300 to-teal-800', label: 'Cerf velours' },
    robot: { emoji: '🤖', gradient: 'from-cyan-300 to-slate-700', label: 'Joueur ordinateur' },
};

export const avatarOf = (avatar: string | null | undefined) => AVATARS[avatar ?? ''] ?? AVATARS['crown-fox'];

/** A player's photo reads "photo:{participant}:{version}" and is served at /photos/{participant}-{version}.webp. */
export const photoUrl = (avatar: string | null | undefined): string | null => {
    const match = /^photo:(\d+):([0-9a-f]{12})$/.exec(avatar ?? '');
    return match ? `/photos/${match[1]}-${match[2]}.webp` : null;
};
