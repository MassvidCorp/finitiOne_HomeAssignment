// en-IL: "₪84.90". he-IL would print "84.90 ₪" wrapped in invisible RTL marks, wrong for an English UI.
const ils = new Intl.NumberFormat('en-IL', { style: 'currency', currency: 'ILS' });
const dateTime = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short' });

/** Agorot → "₪129.90". The only place an amount becomes a decimal, and only for display. */
export function formatAgorot(agorot: number): string {
  return ils.format(agorot / 100);
}

export function formatDateTime(iso: string): string {
  return dateTime.format(new Date(iso));
}
