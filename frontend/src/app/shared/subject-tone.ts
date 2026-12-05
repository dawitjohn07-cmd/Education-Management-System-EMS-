export const SUBJECT_TONES = ['teal', 'sky', 'amber', 'violet', 'rose', 'emerald'] as const;
export type SubjectTone = (typeof SUBJECT_TONES)[number];

const CANONICAL_SUBJECT_TONES: Record<string, SubjectTone> = {
  physics: 'teal',
  mathematics: 'sky',
  math: 'sky',
  english: 'amber',
  chemistry: 'violet',
  history: 'rose',
  biology: 'emerald',
  geography: 'teal',
  civics: 'sky',
};

export function subjectToneFor(subject: string | null | undefined): SubjectTone {
  const normalized = (subject ?? '').trim().toLowerCase();
  if (!normalized) return 'teal';

  const direct = CANONICAL_SUBJECT_TONES[normalized];
  if (direct) return direct;

  let hash = 2166136261;
  for (let index = 0; index < normalized.length; index += 1) {
    hash ^= normalized.charCodeAt(index);
    hash = Math.imul(hash, 16777619);
  }

  return SUBJECT_TONES[Math.abs(hash) % SUBJECT_TONES.length];
}
