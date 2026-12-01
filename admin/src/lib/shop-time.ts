// The shop works in Addis Ababa time, whatever time zone the admin's computer uses.
// The API sends moments like "2027-03-11T21:00:00.000000Z" (= 12 March 00:00 in Addis
// Ababa). Cutting that text ("2027-03-11") shows the wrong day, and saving it again
// moves the date back a day each time. These helpers read and make shop-time values.
// Values the form already holds without a zone ("2027-03-12", "2027-03-12T10:00") are
// shop time already and are kept as they are; the server reads them as shop time too.
export const SHOP_TZ = 'Africa/Addis_Ababa'

const NO_ZONE = /^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?)?$/

function parts(d: Date): Record<string, string> {
  const out: Record<string, string> = {}
  for (const p of new Intl.DateTimeFormat('en-CA', {
    timeZone: SHOP_TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  }).formatToParts(d)) out[p.type] = p.value
  return out
}

/** "YYYY-MM-DDTHH:mm" in shop time, for <input type="datetime-local">; '' when empty. */
export function shopDateTime(v: string | Date | null | undefined): string {
  if (!v) return ''
  if (typeof v === 'string' && NO_ZONE.test(v)) return v.length >= 16 ? v.slice(0, 10) + 'T' + v.slice(11, 16) : v.slice(0, 10) + 'T00:00'
  const d = typeof v === 'string' ? new Date(v) : v
  if (Number.isNaN(d.getTime())) return ''
  const p = parts(d)
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`
}

/** "YYYY-MM-DD" in shop time, for <input type="date">; '' when empty. */
export function shopDate(v: string | Date | null | undefined): string {
  return shopDateTime(v).slice(0, 10)
}

/** Today in shop time ("YYYY-MM-DD"), optionally moved by whole days. */
export function shopToday(addDays = 0, now: Date = new Date()): string {
  const [y, m, d] = shopDate(now).split('-').map(Number)
  return new Date(Date.UTC(y, m - 1, d + addDays)).toISOString().slice(0, 10)
}

/** The first day of this month in shop time ("YYYY-MM-01"). */
export function shopMonthStart(now: Date = new Date()): string {
  return shopToday(0, now).slice(0, 8) + '01'
}

/** Shop time now plus some milliseconds, for datetime-local defaults. */
export function shopNowPlus(ms = 0): string {
  return shopDateTime(new Date(Date.now() + ms))
}
