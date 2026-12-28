/**
 * How an event reads: in the calendar, in the publishing form, and in the
 * announcement committees paste into WhatsApp. Dates arrive as Cairo time and
 * are read as written, whatever zone the browser is in.
 */
const isArabic = (locale) => locale === 'ar';

export function formatDate(text, locale, options) {
  const local = text.length === 10 ? `${text}T12:00:00` : text.slice(0, 19);
  return new Date(local).toLocaleString(isArabic(locale) ? 'ar-EG-u-nu-latn' : (options.hour ? 'en-US' : 'en-GB'), options);
}

export function longDate(text, locale) {
  return formatDate(text, locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

export function timeRange(ev, locale) {
  const time = { hour: 'numeric', minute: '2-digit', hour12: true };
  const range = `${formatDate(ev.start, locale, time)} – ${formatDate(ev.end, locale, time)}`;
  if (new Date(ev.end) - new Date(ev.start) < 24 * 3600 * 1000) return range;
  return `${range} (${isArabic(locale) ? 'حتى' : 'until'} ${formatDate(ev.end, locale, { day: 'numeric', month: 'long' })})`;
}

export function placeText(type, location, locale) {
  const labels = {
    zoom: ['أونلاين عبر زووم', 'Online on Zoom'],
    map: ['المكان على الخريطة', 'See the map for the place'],
    link: ['المكان في الرابط', 'See the link for the place'],
    empty: ['يُعلن المكان لاحقًا', 'Place to be announced']
  }[type];
  return labels ? labels[isArabic(locale) ? 0 : 1] : location;
}

const WEEKS = {
  '1st': ['أول', '1st'],
  '2nd': ['ثاني', '2nd'],
  '3rd': ['ثالث', '3rd'],
  '4th': ['رابع', '4th'],
  '5th': ['خامس', '5th'],
  last: ['آخر', 'last']
};

export function isSeries(recurrence) {
  return Array.isArray(recurrence) && recurrence.length > 0 && !recurrence.includes('once');
}

/** "Every 1st Saturday of the month", from the day the series starts on. */
export function repeatText(recurrence, date, locale) {
  const ar = isArabic(locale);
  if (!isSeries(recurrence)) return ar ? 'لا يتكرر' : 'Does not repeat';

  const day = Number(date.slice(8, 10));
  const name = formatDate(date.slice(0, 10), locale, { weekday: 'long' });
  // "أول سبت": the day goes without its article
  const weekday = ar ? name.replace(/^ال/, '') : name;

  if (recurrence.includes('weekly')) return ar ? `كل ${weekday}` : `Every ${weekday}`;
  if (recurrence.includes('monthly')) return ar ? `يوم ${day} من كل شهر` : `Every month on day ${day}`;
  if (recurrence.includes('every_two_months')) return ar ? `يوم ${day} كل شهرين` : `Every two months on day ${day}`;
  const weeks = Object.keys(WEEKS).filter((week) => recurrence.includes(week)).map((week) => WEEKS[week][ar ? 0 : 1]);
  return ar ? `${weeks.join(' و')} ${weekday} من كل شهر` : `Every ${weeks.join(' and ')} ${weekday} of the month`;
}

/** The repeat patterns that fit this date, simplest first. */
export function repeatChoices(date) {
  const [year, month, day] = date.split('-').map(Number);
  const nth = ['1st', '2nd', '3rd', '4th'][Math.ceil(day / 7) - 1];
  const isLast = day + 7 > new Date(year, month, 0).getDate();
  return ['once', 'weekly', nth, isLast && 'last', 'monthly', 'every_two_months'].filter(Boolean);
}

const KINDS = {
  activities: ['نشاط', 'Activity'],
  meetings: ['اجتماع خدمة', 'Service meeting'],
  online: ['أونلاين', 'Online']
};

/** What an event's colour stands for. Same rules as EventPresenter::kind(). */
export function eventKind(ev) {
  const type = ev.location_info?.type;
  if (type === 'zoom' || (type === 'text' && /zoom|online|زو+م|[أا]ونلاين/iu.test(ev.location || ''))) return 'online';
  return ev.is_featured || !isSeries(ev.recurrence) ? 'activities' : 'meetings';
}

export function kindText(kind, locale) {
  return KINDS[kind][isArabic(locale) ? 0 : 1];
}

export function eventPath(ev, locale) {
  return `/${locale}/events/${ev.id}${isSeries(ev.recurrence) ? `/${ev.start.slice(0, 10)}` : ''}`;
}

/** Always Arabic: this is what goes into the groups. */
export function announcement(ev) {
  const description = (ev.description || '').trim();
  return [
    `📣 *${ev.title.replace(/\*/g, '').trim()}*`,
    '',
    `🗓️ ${longDate(ev.start.slice(0, 10), 'ar')}`,
    `🕒 ${timeRange(ev, 'ar')}`,
    isSeries(ev.recurrence) && `🔁 ${repeatText(ev.recurrence, ev.series_start || ev.start, 'ar')}`,
    `📍 ${placeText(ev.location_info?.type || 'empty', ev.location, 'ar')}`,
    ev.organizer ? `👥 ${ev.organizer}` : null,
    description ? `\n${description.length > 400 ? `${description.slice(0, 400).trimEnd()}…` : description}` : null,
    '',
    'التفاصيل والإضافة إلى التقويم:',
    location.origin + eventPath(ev, 'ar')
  ].filter((line) => line || line === '').join('\n');
}
