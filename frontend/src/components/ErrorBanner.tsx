import { ApiError } from '../api/client';
import { Icon } from './Icon';

/** Shows an API error's message, with a retry action when one is given. */
export function ErrorBanner({ error, onRetry }: { error: Error; onRetry?: () => void }) {
  const requestId = error instanceof ApiError ? error.requestId : null;

  return (
    <div className="banner banner--error" role="alert">
      <Icon name="alert" className="banner__icon" />
      <div className="banner__body">
        <p className="banner__title">{error.message}</p>
        {requestId && <p className="banner__meta">Request id <code>{requestId}</code></p>}
        {onRetry && (
          <button type="button" className="button button--secondary button--sm" onClick={onRetry}>
            <Icon name="refresh" size={15} />
            Try again
          </button>
        )}
      </div>
    </div>
  );
}
