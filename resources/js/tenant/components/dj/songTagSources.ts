import type { SongTagSource } from '@/types';

/** Tags no one added by hand stand out with an icon. */
export const songTagSourceIcons: Record<SongTagSource, string | undefined> = {
    manual: undefined,
    rekordbox: 'i-lucide-disc-3',
    ai: 'i-lucide-sparkles',
};
