import { Link, NavLink, Outlet, ScrollRestoration } from 'react-router';
import { Icon } from './components/Icon';
import { UserMenu } from './features/auth/UserMenu';
import { useMe } from './features/auth/useMe';
import { useCart } from './features/cart/CartContext';

export function AppLayout() {
  const { cart } = useCart();
  const me = useMe();
  const units = Object.values(cart.lines).reduce((sum, quantity) => sum + quantity, 0);

  return (
    <div className="app">
      <header className="topbar">
        <div className="topbar__inner">
          <Link to="/" className="brand" aria-label="Marketplace home">
            <BrandMark />
            <span className="brand__name">Marketplace</span>
          </Link>
          <nav className="topbar__nav" aria-label="Main">
            <NavLink to="/" end className="topbar__link">
              Catalog
            </NavLink>
            {me.data && (
              <NavLink to="/account/orders" className="topbar__link">
                My orders
              </NavLink>
            )}
          </nav>
          <div className="topbar__actions">
            {me.isPending ? null : me.data ? (
              <UserMenu customer={me.data} />
            ) : (
              <>
                <Link to="/login" className="button button--ghost button--sm">
                  Sign in
                </Link>
                <Link to="/register" className="button button--primary button--sm">
                  Create account
                </Link>
              </>
            )}
            <Link to="/review" className="cart-button" aria-label={`Review cart, ${String(units)} items`}>
              <Icon name="cart" size={19} />
              {units > 0 && <span className="cart-button__count">{units > 99 ? '99+' : units}</span>}
            </Link>
          </div>
        </div>
      </header>
      <main className="page">
        <Outlet />
      </main>
      <footer className="footer">
        <div className="footer__inner">
          <span>Prices in ILS. The lowest vendor price is picked for you, and confirmed again at checkout.</span>
          <span className="footer__secure">
            <Icon name="shield" size={15} />
            Secure checkout
          </span>
        </div>
      </footer>
      <ScrollRestoration />
    </div>
  );
}

function BrandMark() {
  return (
    <svg className="brand__mark" width="28" height="28" viewBox="0 0 32 32" aria-hidden="true">
      <defs>
        <linearGradient id="brand-gradient" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#6366f1" />
          <stop offset="1" stopColor="#4338ca" />
        </linearGradient>
      </defs>
      <rect width="32" height="32" rx="8" fill="url(#brand-gradient)" />
      <path d="M9 11.5h6v6H9zM17 11.5h6v6h-6zM13 19.5h6v6h-6z" fill="#fff" opacity="0.95" transform="translate(0 -2.5)" />
    </svg>
  );
}
