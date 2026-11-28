import { useState } from 'react';
import { Link } from 'react-router';
import type { Customer } from '../../api/types';
import { Avatar } from '../../components/Avatar';
import { Icon } from '../../components/Icon';
import { useLogout } from './useAuthActions';

export const TIER_LABEL = { none: 'Standard', silver: 'Silver', gold: 'Gold' } as const;

/** The signed-in customer's menu: who they are, their orders, sign out. */
export function UserMenu({ customer }: { customer: Customer }) {
  const [open, setOpen] = useState(false);
  const logout = useLogout();
  const close = () => {
    setOpen(false);
  };

  return (
    <div
      className="menu"
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget)) close();
      }}
      onKeyDown={(e) => {
        if (e.key === 'Escape') close();
      }}
    >
      <button type="button" className="menu__trigger" aria-expanded={open} aria-haspopup="menu" onClick={() => { setOpen(!open); }}>
        <Avatar id={customer.id} name={customer.name} size="sm" />
        <span className="menu__name">{customer.name}</span>
        <span className={`tier tier--${customer.loyalty_tier}`}>{TIER_LABEL[customer.loyalty_tier]}</span>
        <Icon name="chevronDown" size={16} className="menu__chevron" />
      </button>
      {open && (
        <div className="menu__popover" role="menu">
          <Link to="/account/orders" role="menuitem" className="menu__item" onClick={close}>
            <Icon name="box" size={16} />
            My orders
          </Link>
          <button
            type="button"
            role="menuitem"
            className="menu__item"
            disabled={logout.isPending}
            onClick={() => {
              logout.mutate(undefined, { onSuccess: close });
            }}
          >
            <Icon name="logout" size={16} />
            Sign out
          </button>
        </div>
      )}
    </div>
  );
}
