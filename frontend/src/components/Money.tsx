import { formatAgorot } from '../lib/format';

/** Formats integer agorot; the only place money is displayed. */
export function Money({ agorot, className }: { agorot: number; className?: string }) {
  return <span className={className ? `money ${className}` : 'money'}>{formatAgorot(agorot)}</span>;
}
