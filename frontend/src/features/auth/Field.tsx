import { useId, type InputHTMLAttributes } from 'react';

type FieldProps = { label: string; error?: string | undefined; hint?: string } & InputHTMLAttributes<HTMLInputElement>;

/** A labelled input with its error tied to it for screen readers. */
export function Field({ label, error, hint, ...input }: FieldProps) {
  const id = useId();
  const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;

  return (
    <div className={error ? 'field field--invalid' : 'field'}>
      <label htmlFor={id} className="field__label">
        {label}
      </label>
      <input id={id} className="field__input" aria-invalid={error ? true : undefined} aria-describedby={describedBy} {...input} />
      {error ? (
        <p id={`${id}-error`} className="field__error">
          {error}
        </p>
      ) : (
        hint && (
          <p id={`${id}-hint`} className="field__hint">
            {hint}
          </p>
        )
      )}
    </div>
  );
}

/** The first message for a field from a VALIDATION_FAILED error's details.fields. */
export function fieldError(details: Record<string, unknown> | undefined, field: string): string | undefined {
  const fields = details?.fields;
  if (typeof fields !== 'object' || fields === null || !(field in fields)) return undefined;
  const messages = (fields as Record<string, unknown>)[field];
  return Array.isArray(messages) && typeof messages[0] === 'string' ? messages[0] : undefined;
}
