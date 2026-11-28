import { Icon } from './Icon';

const STEPS = ['Cart', 'Review', 'Confirmation'] as const;

/** Where the shopper is in checkout. `current` is the 0-based active step. */
export function CheckoutSteps({ current }: { current: number }) {
  return (
    <ol className="steps" aria-label="Checkout progress">
      {STEPS.map((step, index) => {
        const state = index < current ? 'done' : index === current ? 'current' : 'todo';
        return (
          <li key={step} className={`steps__item steps__item--${state}`} aria-current={state === 'current' ? 'step' : undefined}>
            <span className="steps__marker">{state === 'done' ? <Icon name="check" size={14} /> : index + 1}</span>
            {step}
          </li>
        );
      })}
    </ol>
  );
}
