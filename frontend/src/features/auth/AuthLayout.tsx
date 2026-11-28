import type { ReactNode } from 'react';

/** The centred card the sign-in and sign-up pages share. */
export function AuthLayout({ title, lead, children, footer }: { title: string; lead: string; children: ReactNode; footer: ReactNode }) {
  return (
    <section className="auth" aria-labelledby="auth-title">
      <div className="card auth__card">
        <header className="auth__head">
          <h1 id="auth-title">{title}</h1>
          <p className="auth__lead">{lead}</p>
        </header>
        {children}
        <p className="auth__footer">{footer}</p>
      </div>
    </section>
  );
}
