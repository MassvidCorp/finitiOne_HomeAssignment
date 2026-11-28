import type { ReactNode } from 'react';
import { Icon, type IconName } from './Icon';

/** Shown when a list has nothing to display. */
export function EmptyState({ title, icon = 'box', children }: { title: string; icon?: IconName; children?: ReactNode }) {
  return (
    <div className="empty">
      <span className="empty__icon">
        <Icon name={icon} size={22} />
      </span>
      <p className="empty__title">{title}</p>
      {children}
    </div>
  );
}
