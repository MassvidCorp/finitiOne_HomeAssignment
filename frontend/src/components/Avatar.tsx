/** Initials on a tint picked from the id, so a vendor or customer keeps its colour everywhere. */
const TINTS = 6;

export function Avatar({ id, name, size = 'md' }: { id: number; name: string; size?: 'sm' | 'md' | 'lg' }) {
  const initials = name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word.charAt(0).toUpperCase())
    .join('');

  return (
    <span className={`avatar avatar--${size} avatar--tint-${String(id % TINTS)}`} aria-hidden="true">
      {initials}
    </span>
  );
}
