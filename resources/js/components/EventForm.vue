<template>
  <Teleport to="body">
    <!-- A click outside does not close it, so nobody loses what they typed -->
    <dialog ref="dialog" class="ef" :dir="isRtl ? 'rtl' : 'ltr'" aria-labelledby="efTitle" @cancel.prevent="close" @close="closed">
      <button type="button" class="ef-close" :aria-label="t('Close', 'إغلاق')" @click="close">✕</button>

      <!-- Saved: what to do next -->
      <div v-if="saved" class="ef-done">
        <h2 id="efTitle" ref="doneTitle" tabindex="-1">✓ {{ isEdit ? t('Changes saved', 'تم حفظ التعديلات') : t('Your event is published', 'تم نشر الحدث') }}</h2>
        <p>{{ t('Tell people about it: copy this and paste it into WhatsApp.', 'أخبر الناس به: انسخ هذا النص والصقه في واتساب.') }}</p>
        <div class="ef-announcement" dir="rtl">{{ announcementText }}</div>
        <p v-if="copyFailed" class="ef-error" role="alert">{{ t('Could not copy. Select the text above and copy it.', 'تعذر النسخ. حدد النص أعلاه وانسخه.') }}</p>
        <div class="ef-actions">
          <button type="button" class="ef-btn" @click="copyAnnouncement"><span role="status">{{ copied ? t('Copied', 'تم النسخ') : t('Copy WhatsApp announcement', 'انسخ إعلان واتساب') }}</span></button>
          <a class="ef-btn ef-quiet" :href="savedPath">{{ t('Open its page', 'افتح صفحته') }}</a>
          <button type="button" class="ef-btn ef-quiet" @click="close">{{ t('Done', 'تم') }}</button>
        </div>
      </div>

      <form v-else-if="form" novalidate @submit.prevent="save">
        <h2 id="efTitle">{{ heading }}</h2>
        <p v-if="isEdit && isSeriesOriginally" class="ef-note">{{ t('This event repeats: changes apply to every date.', 'هذا حدث متكرر: تنطبق التعديلات على جميع مواعيده.') }}</p>

        <div class="ef-field">
          <label for="efName">{{ t('Title', 'العنوان') }}</label>
          <input id="efName" v-model="form.title" type="text" maxlength="255" dir="auto" v-bind="invalid('title')" autofocus>
          <p v-if="errors.title" id="efError-title" class="ef-error">{{ errors.title }}</p>
        </div>

        <div class="ef-when">
          <div class="ef-field ef-date">
            <label for="efDate">{{ isEdit && isSeriesOriginally ? t('First date', 'أول موعد') : t('Date', 'التاريخ') }}</label>
            <input id="efDate" ref="date" :value="form.date" type="date" v-bind="invalid('date')" @change="setDate($event.target.value)">
          </div>
          <div class="ef-field">
            <label for="efStart">{{ t('Starts', 'يبدأ') }}</label>
            <input id="efStart" :value="form.start" type="time" v-bind="invalid('start')" @change="setStart($event.target.value)">
          </div>
          <div class="ef-field">
            <label for="efEnd">{{ t('Ends', 'ينتهي') }}</label>
            <input id="efEnd" v-model="form.end" type="time" v-bind="invalid('end')">
          </div>
        </div>
        <p v-if="errors.date" id="efError-date" class="ef-error">{{ errors.date }}</p>
        <p v-if="errors.start" id="efError-start" class="ef-error">{{ errors.start }}</p>
        <p v-if="errors.end" id="efError-end" class="ef-error">{{ errors.end }}</p>

        <div v-if="nightStart" class="ef-note ef-warn" role="status">
          <p>{{ t(`This starts at ${clock(form.start)}, after midnight.`, `يبدأ الساعة ${clock(form.start)} بعد منتصف الليل.`) }}</p>
          <button type="button" class="ef-btn ef-quiet" @click="toAfternoon">{{ t(`Change to ${clock(nightStart)}`, `غيّرها إلى ${clock(nightStart)}`) }}</button>
        </div>
        <p v-if="isPast" class="ef-note ef-warn" role="status">{{ t('This date has already passed.', 'هذا التاريخ مضى بالفعل.') }}</p>
        <p v-if="endsNextDay" class="ef-hint">{{ t('Ends the next day.', 'ينتهي في اليوم التالي.') }}</p>

        <label class="ef-check"><input type="checkbox" :checked="form.days > 0" @change="form.days = $event.target.checked ? 1 : 0">{{ t('Lasts more than one day', 'يستمر أكثر من يوم') }}</label>
        <div v-if="form.days > 0" class="ef-field">
          <label for="efLastDay">{{ t('Last day', 'آخر يوم') }}</label>
          <input id="efLastDay" :value="lastDay" type="date" :min="form.date" @change="setLastDay($event.target.value)">
        </div>

        <div class="ef-field">
          <label for="efRepeat">{{ t('Repeats', 'التكرار') }}</label>
          <select id="efRepeat" v-model="form.repeat" :disabled="!form.date" @change="repeatTouched = true">
            <option v-for="choice in choices" :key="choice" :value="choice">{{ repeatText(choice.split(','), form.date || today, locale) }}</option>
          </select>
          <div v-if="repeats && dates.length" class="ef-hint" role="status">
            {{ t('Next dates:', 'المواعيد القادمة:') }}
            <ul><li v-for="date in dates" :key="date.start">{{ longDate(date.start.slice(0, 10), locale) }}</li></ul>
          </div>
          <p v-if="startsLater" class="ef-note ef-warn">{{ t('The date above does not match this pattern, so it will not be one of the dates.', 'التاريخ أعلاه لا يوافق هذا التكرار، لذلك لن يكون ضمن المواعيد.') }}</p>
        </div>

        <div class="ef-field">
          <label for="efPlace">{{ t('Place', 'المكان') }}</label>
          <input id="efPlace" v-model="form.location" type="text" maxlength="255" dir="auto" v-bind="invalid('location')" :placeholder="t('Address, map link or Zoom link', 'عنوان أو رابط خريطة أو رابط زووم')">
          <p v-if="errors.location" id="efError-location" class="ef-error">{{ errors.location }}</p>
          <p v-else-if="!form.location.trim()" class="ef-hint">{{ t('Left empty, people see “Place to be announced”.', 'إذا تركته فارغًا سيظهر للناس «يُعلن المكان لاحقًا».') }}</p>
        </div>

        <div ref="organizer" class="ef-field ef-organizer">
          <label id="efOrganizerLabel" for="efOrganizer">{{ t('Organizer', 'المنظم') }}</label>
          <button id="efOrganizer" type="button" class="ef-picker" :aria-expanded="picking" aria-labelledby="efOrganizerLabel efOrganizerValue" v-bind="invalid('organizer')" @click="togglePicker">
            <span id="efOrganizerValue">{{ form.organizer || t('Choose who organizes it', 'اختر الجهة المنظمة') }}</span><span aria-hidden="true">▾</span>
          </button>
          <div v-if="picking" class="ef-options" @keydown.esc.stop.prevent="closePicker">
            <input ref="organizerSearch" v-model="organizerQuery" type="search" :aria-label="t('Search organizers', 'ابحث عن جهة منظمة')" :placeholder="t('Search', 'ابحث')" @keydown.enter.prevent>
            <div class="ef-options-list">
              <template v-for="group in organizers" :key="group.key">
                <p>{{ group.label }}</p>
                <button v-for="option in group.options" :key="option.value" type="button" :aria-pressed="option.value === form.organizer" @click="pick(option.value)">
                  {{ option.label }}<small v-if="option.secondary">{{ option.secondary }}</small>
                </button>
              </template>
              <p v-if="!organizers.length">{{ t('Nothing matches', 'لا توجد نتائج') }}</p>
            </div>
          </div>
          <p v-if="errors.organizer" id="efError-organizer" class="ef-error">{{ errors.organizer }}</p>
        </div>

        <details class="ef-more" :open="moreOpen">
          <summary>{{ t('More options', 'خيارات أخرى') }}</summary>
          <div class="ef-field">
            <label for="efText">{{ t('Details', 'التفاصيل') }}</label>
            <textarea id="efText" v-model="form.description" rows="4" dir="auto"></textarea>
          </div>
          <div class="ef-field" role="group" aria-labelledby="efColor">
            <span id="efColor" class="ef-label">{{ t('Colour in the calendar', 'اللون في التقويم') }}</span>
            <div class="ef-colors">
              <button v-for="(name, color) in colors" :key="color" type="button" :aria-label="name" :aria-pressed="form.color === color" :style="{ '--c': color }" @click="form.color = color"></button>
              <input v-model="form.color" type="color" :aria-label="t('Another colour', 'لون آخر')">
            </div>
          </div>
          <label class="ef-check"><input v-model="form.is_featured" type="checkbox"><span>{{ t('Highlight this event', 'تمييز هذا الحدث') }}
            <small>{{ t('A repeating event then also shows under Activities.', 'الحدث المتكرر يظهر عندها ضمن الأنشطة أيضًا.') }}</small></span></label>
          <label v-if="canManage" class="ef-check"><input v-model="form.is_hero" type="checkbox"><span>{{ t('Main banner on the homepage', 'الحدث الرئيسي في الصفحة الرئيسية') }}
            <small>{{ t('Replaces the event there now.', 'يحل محل الحدث المعروض الآن.') }}</small></span></label>
        </details>

        <p v-if="errors.form" class="ef-error ef-form-error" role="alert">{{ errors.form }}</p>
        <div class="ef-actions">
          <button type="submit" class="ef-btn" :disabled="saving">{{ saving ? t('Saving…', 'جارٍ الحفظ…') : (isEdit ? t('Save changes', 'حفظ التعديلات') : t('Publish', 'نشر')) }}</button>
          <button type="button" class="ef-btn ef-quiet" @click="close">{{ t('Cancel', 'إلغاء') }}</button>
        </div>
      </form>
    </dialog>
  </Teleport>
</template>

<script>
import { confirmAction } from '../confirm.js';
import { announcement, eventPath, formatDate, isSeries, longDate, repeatChoices, repeatText } from '../eventText';

const DAY = 24 * 3600 * 1000;
const iso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const addDays = (date, days) => {
  const day = new Date(`${date}T12:00:00`);
  day.setDate(day.getDate() + days);
  return iso(day);
};
const daysBetween = (from, to) => Math.round((new Date(`${to}T12:00:00`) - new Date(`${from}T12:00:00`)) / DAY);
const minutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const toTime = (total) => {
  const inDay = ((total % 1440) + 1440) % 1440;
  return `${String(Math.floor(inDay / 60)).padStart(2, '0')}:${String(inDay % 60).padStart(2, '0')}`;
};

export default {
  name: 'EventForm',
  props: {
    locale: { type: String, required: true },
    storeUrl: { type: String, required: true },
    csrfToken: { type: String, default: '' },
    canManage: { type: Boolean, default: false },
    organizerGroups: { type: Array, default: () => [] },
    defaultOrganizer: { type: String, default: '' }
  },
  // saved: right after saving; done: once the person has closed the window
  emits: ['saved', 'done'],
  data() {
    return {
      form: null,
      original: null,
      snapshot: '',
      duplicating: false,
      repeatTouched: false,
      moreOpen: false,
      errors: {},
      saving: false,
      saved: null,
      copied: false,
      copyFailed: false,
      dates: [],
      picking: false,
      organizerQuery: ''
    };
  },
  computed: {
    isRtl() {
      return this.locale === 'ar';
    },
    today() {
      return iso(new Date());
    },
    isEdit() {
      return Boolean(this.original);
    },
    isSeriesOriginally() {
      return isSeries(this.original?.recurrence);
    },
    heading() {
      if (this.isEdit) return this.t('Edit event', 'تعديل الحدث');
      return this.duplicating ? this.t('Copy of an event: choose its date', 'نسخة من حدث: اختر تاريخها') : this.t('New event', 'حدث جديد');
    },
    repeats() {
      return this.form.repeat !== 'once';
    },
    choices() {
      const fitting = repeatChoices(this.form.date || this.today);
      // Whatever is chosen stays on the list, even when the date no longer fits it
      return fitting.includes(this.form.repeat) ? fitting : [...fitting, this.form.repeat];
    },
    endsNextDay() {
      return !this.form.days && Boolean(this.form.start && this.form.end) && this.form.end <= this.form.start;
    },
    lastDay() {
      return this.form.date ? addDays(this.form.date, this.form.days) : '';
    },
    startValue() {
      return this.form?.date && this.form.start ? `${this.form.date}T${this.form.start}` : '';
    },
    endValue() {
      if (!this.form?.date || !this.form.end) return '';
      return `${addDays(this.form.date, this.form.days || (this.endsNextDay ? 1 : 0))}T${this.form.end}`;
    },
    // Set when a start like 2:00 AM was probably meant as 2:00 PM
    nightStart() {
      return this.form.start && this.form.start < '06:00' ? toTime(minutes(this.form.start) + 720) : '';
    },
    isPast() {
      return !this.isEdit && Boolean(this.form.date) && this.form.date < this.today;
    },
    startsLater() {
      return !this.isEdit && this.repeats && !this.isPast && this.dates.length > 0 && this.dates[0].start.slice(0, 10) !== this.form.date;
    },
    organizers() {
      const query = this.organizerQuery.trim().toLowerCase();
      return this.organizerGroups
        .map((group) => ({ ...group, options: (group.options || []).filter((option) => `${option.label} ${option.search_text}`.toLowerCase().includes(query)) }))
        .filter((group) => group.options.length);
    },
    colors() {
      return {
        '#00698f': this.t('Blue', 'أزرق'),
        '#28a745': this.t('Green', 'أخضر'),
        '#dc3545': this.t('Red', 'أحمر'),
        '#fd7e14': this.t('Orange', 'برتقالي'),
        '#6f42c1': this.t('Purple', 'بنفسجي'),
        '#17a2b8': this.t('Turquoise', 'فيروزي')
      };
    },
    savedPath() {
      return eventPath(this.saved, this.locale);
    },
    announcementText() {
      return announcement(this.saved);
    }
  },
  watch: {
    // A message goes away as soon as its field is right
    form: {
      deep: true,
      handler() {
        if (!this.form || !Object.keys(this.errors).length) return;
        const still = this.check();
        this.errors = Object.fromEntries(Object.entries(this.errors).filter(([field]) => field in still));
      }
    },
    'form.repeat': 'previewDates',
    startValue: 'previewDates',
    endValue: 'previewDates'
  },
  mounted() {
    document.addEventListener('click', this.clickOutsidePicker);
  },
  beforeUnmount() {
    document.removeEventListener('click', this.clickOutsidePicker);
    clearTimeout(this.previewTimer);
  },
  methods: {
    repeatText,
    longDate,
    t(en, ar) {
      return this.isRtl ? ar : en;
    },
    clock(time) {
      return formatDate(`2027-01-01T${time}:00`, this.locale, { hour: 'numeric', minute: '2-digit', hour12: true });
    },
    openNew(date = '') {
      this.show({ title: '', date: date || '', start: '', end: '', days: 0, repeat: 'once', location: '', organizer: this.defaultOrganizer, description: '', color: '#00698f', is_featured: false, is_hero: false });
    },
    openEdit(ev) {
      this.show(this.valuesOf(ev), ev);
    },
    openCopy(ev) {
      this.show({ ...this.valuesOf(ev), date: '', is_hero: false }, null, true);
    },
    // The dates the series was saved with, not those of the occurrence that was clicked:
    // saving an occurrence's dates would move the whole series
    valuesOf(ev) {
      const [start, end] = [ev.series_start || ev.start, ev.series_end || ev.end];
      const days = daysBetween(start.slice(0, 10), end.slice(0, 10));
      const overnight = days === 1 && end.slice(11, 16) <= start.slice(11, 16);
      return {
        title: ev.title,
        date: start.slice(0, 10),
        start: start.slice(11, 16),
        end: end.slice(11, 16),
        days: overnight ? 0 : days,
        repeat: isSeries(ev.recurrence) ? ev.recurrence.join(',') : 'once',
        location: ev.location || '',
        organizer: ev.organizer || '',
        description: ev.description || '',
        color: ev.color || '#00698f',
        is_featured: Boolean(ev.is_featured),
        is_hero: Boolean(ev.is_hero)
      };
    },
    async show(values, original = null, duplicating = false) {
      Object.assign(this, { form: values, original, duplicating, saved: null, errors: {}, dates: [], picking: false, copied: false, copyFailed: false, repeatTouched: false });
      this.moreOpen = Boolean(values.description || values.is_featured || values.is_hero);
      this.snapshot = JSON.stringify(values);
      this.previewDates();
      await this.$nextTick();
      this.$refs.dialog.showModal();
      this.$refs.dialog.scrollTop = 0;
      if (duplicating) this.$refs.date.focus();
    },
    async close() {
      const typed = !this.saved && JSON.stringify(this.form) !== this.snapshot;
      if (typed && !await confirmAction({
        message: this.t('Close without saving?', 'هل تريد الإغلاق دون حفظ؟'),
        confirmText: this.t('Close', 'إغلاق'),
        cancelText: this.t('Keep editing', 'متابعة الكتابة'),
      })) return;
      this.$refs.dialog.close();
    },
    closed() {
      const saved = this.saved;
      this.form = this.saved = null;
      if (saved) this.$emit('done');
    },
    setDate(date) {
      const before = this.form.date;
      this.form.date = date;
      if (!date || this.isEdit) return;
      // "Every 1st Saturday" follows the new date: the 2nd Tuesday, say
      const nth = /^(1st|2nd|3rd|4th|last)$/;
      if (before && nth.test(this.form.repeat) && !repeatChoices(date).includes(this.form.repeat)) {
        this.form.repeat = repeatChoices(date).find((choice) => nth.test(choice));
      }
    },
    setStart(start) {
      const { start: before, end } = this.form;
      // The length stays the same; a new event gets two hours
      const length = before && end ? minutes(end) - minutes(before) : 120;
      this.form.start = start;
      if (start && (!end || before)) this.form.end = toTime(minutes(start) + length);
    },
    setLastDay(day) {
      if (day && this.form.date) this.form.days = Math.max(0, daysBetween(this.form.date, day));
    },
    toAfternoon() {
      this.setStart(this.nightStart);
    },
    invalid(field) {
      return this.errors[field] ? { 'aria-invalid': 'true', 'aria-describedby': `efError-${field}` } : {};
    },
    togglePicker() {
      if (this.picking) return this.closePicker();
      this.organizerQuery = '';
      this.picking = true;
      this.$nextTick(() => this.$refs.organizerSearch.focus());
    },
    closePicker() {
      this.picking = false;
      document.getElementById('efOrganizer').focus();
    },
    pick(value) {
      this.form.organizer = value;
      this.closePicker();
    },
    clickOutsidePicker(e) {
      if (this.picking && !this.$refs.organizer?.contains(e.target)) this.picking = false;
    },
    // The server works the dates out, so the preview is what will really be published
    previewDates() {
      clearTimeout(this.previewTimer);
      if (!this.form || !this.repeats || !this.startValue || !this.endValue) {
        this.dates = [];
        return;
      }
      this.previewTimer = setTimeout(async () => { this.dates = await this.fetchDates(); }, 200);
    },
    async fetchDates() {
      const request = (this.lastPreview = Symbol('preview'));
      const query = new URLSearchParams({ start: this.startValue, end: this.endValue });
      this.form.repeat.split(',').forEach((pattern) => query.append('recurrence[]', pattern));
      try {
        const res = await fetch(`${this.storeUrl}/preview?${query}`, { headers: { Accept: 'application/json' } });
        const dates = res.ok ? (await res.json()).dates : [];
        return request === this.lastPreview ? dates : this.dates;
      } catch {
        return [];
      }
    },
    check() {
      const { title, date, start, end, organizer } = this.form;
      const errors = {};
      if (!title.trim()) errors.title = this.t('Give the event a title.', 'اكتب عنوان الحدث.');
      if (!date) errors.date = this.t('Choose a date.', 'اختر التاريخ.');
      if (!start) errors.start = this.t('Choose when it starts.', 'اختر وقت البدء.');
      if (!end) errors.end = this.t('Choose when it ends.', 'اختر وقت الانتهاء.');
      if (!organizer) errors.organizer = this.t('Choose who organizes it.', 'اختر الجهة المنظمة.');
      return errors;
    },
    async showErrors(errors) {
      this.errors = errors;
      await this.$nextTick();
      this.$refs.dialog.querySelector('[aria-invalid="true"], .ef-form-error')?.scrollIntoView({ block: 'center' });
      this.$refs.dialog.querySelector('[aria-invalid="true"]')?.focus();
    },
    async save() {
      const problems = this.check();
      await this.showErrors(problems);
      if (Object.keys(problems).length || this.saving) return;

      const { title, location, organizer, description, color, is_featured, repeat } = this.form;
      const payload = { title: title.trim(), start: this.startValue, end: this.endValue, location: location.trim(), organizer, description, color, is_featured, recurrence: repeat.split(',') };
      if (this.canManage) payload.is_hero = this.form.is_hero;
      if (this.isEdit) {
        // Leave alone what was not changed here: older events may hold a repeat pattern
        // or an organizer's name that is no longer on our lists
        const before = JSON.parse(this.snapshot);
        if (repeat === before.repeat) delete payload.recurrence;
        if (organizer === before.organizer) delete payload.organizer;
      }

      this.saving = true;
      try {
        const res = await fetch(this.isEdit ? `${this.storeUrl}/${this.original.id}` : this.storeUrl, {
          method: this.isEdit ? 'PUT' : 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
          body: JSON.stringify(payload)
        });
        const body = await res.json().catch(() => ({}));
        if (!res.ok) return this.showErrors(this.serverErrors(res.status, body));

        const event = body.data || body;
        // A series is announced with its next date, which may be long after its first
        const next = this.repeats ? (await this.fetchDates())[0] : null;
        this.saved = next ? { ...event, start: next.start, end: next.end } : event;
        this.$emit('saved');
        await this.$nextTick();
        this.$refs.dialog.scrollTop = 0;
        this.$refs.doneTitle.focus();
      } catch {
        this.showErrors({ form: this.t('No connection. Your text is still here: try again in a moment.', 'لا يوجد اتصال. ما كتبته ما زال هنا: حاول مرة أخرى بعد قليل.') });
      } finally {
        this.saving = false;
      }
    },
    serverErrors(status, body) {
      if (status === 422 && body.errors) {
        const known = ['title', 'start', 'end', 'location', 'organizer'];
        const errors = {};
        for (const [field, messages] of Object.entries(body.errors)) {
          if (known.includes(field)) errors[field] = messages[0];
          else errors.form = messages[0];
        }
        if (errors.organizer) errors.organizer = this.t('Choose the organizer from the list.', 'اختر الجهة المنظمة من القائمة.');
        return errors;
      }
      if (status === 401 || status === 419) return { form: this.t('You have been signed out. Sign in again in another tab, then copy your text over: it is still here.', 'انتهت جلستك. سجّل الدخول من جديد في نافذة أخرى ثم انقل ما كتبته: ما زال هنا.') };
      if (status === 403) return { form: this.t('You can only change events you added.', 'يمكنك تعديل الأحداث التي أضفتها فقط.') };
      return { form: this.t('It was not saved. Try again in a moment.', 'لم يتم الحفظ. حاول مرة أخرى بعد قليل.') };
    },
    async copyAnnouncement() {
      try {
        await navigator.clipboard.writeText(this.announcementText);
        this.copied = true;
        this.copyFailed = false;
      } catch {
        this.copyFailed = true;
      }
    }
  }
};
</script>

<style scoped>
.ef { width: calc(100% - 24px); max-width: 560px; max-height: calc(100dvh - 24px); margin: auto; padding: 20px; border: 0; border-radius: 20px; background: #fff; color: #1f2937; text-align: start; }
.ef::backdrop { background: rgba(15, 23, 42, 0.5); }
.ef :is(h2, p, label, li) { text-align: start; }
.ef h2 { margin: 0 0 14px; padding-inline-end: 44px; font-size: 1.25rem; font-weight: 700; color: #1f2937; }
.ef h2:focus { outline: none; }
.ef-close { position: absolute; top: 10px; inset-inline-end: 10px; width: 44px; height: 44px; border: 0; border-radius: 12px; background: none; color: #475569; font-size: 1.1rem; }

.ef-field { margin-bottom: 14px; }
.ef-field > label, .ef-label { display: block; margin-bottom: 4px; font-size: 0.92rem; font-weight: 700; color: #334155; }
.ef-field :is(input:not([type="color"]), select, textarea), .ef-picker { width: 100%; min-width: 0; min-height: 46px; padding: 8px 12px; border: 1px solid #94a3b8; border-radius: 12px; background: #fff; color: #1f2937; font-size: 1rem; text-align: start; }
.ef-field :is(input, button)[aria-invalid="true"] { border: 2px solid #b91c1c; }
.ef-field ::placeholder { color: #64748b; opacity: 1; }
.ef :is(button, a, input, select, textarea, summary):focus-visible { outline: 3px solid #f59e0b !important; outline-offset: 1px !important; box-shadow: none !important; }
.ef-when { display: grid; grid-template-columns: 1.4fr 1fr 1fr; gap: 0 10px; }
.ef-when .ef-field { margin-bottom: 8px; }

.ef-hint { margin: 4px 0 10px; color: #475569; font-size: 0.9rem; }
.ef-hint ul { margin: 2px 0 0; padding-inline-start: 20px; }
.ef-error { margin: 4px 0 8px; color: #b91c1c; font-size: 0.92rem; font-weight: 600; }
.ef-form-error { padding: 10px 14px; border-radius: 12px; background: #fef2f2; }
.ef-note { margin: 0 0 12px; padding: 10px 14px; border-radius: 12px; background: #eef7fa; color: #075985; font-size: 0.92rem; }
.ef-warn { background: #fef3c7; color: #713f12; }
.ef-warn p { margin: 0 0 8px; }

.ef-check { display: flex; align-items: center; gap: 10px; min-height: 44px; margin-bottom: 6px; color: #1f2937; font-weight: 600; cursor: pointer; }
.ef-check input { flex: 0 0 22px; width: 22px; height: 22px; accent-color: #00698f; }
.ef-check small { display: block; color: #475569; font-weight: 400; }

.ef-organizer { position: relative; }
.ef-picker { display: flex; justify-content: space-between; gap: 10px; }
.ef-options { margin-top: 6px; padding: 8px; border: 1px solid #94a3b8; border-radius: 12px; background: #f8fafc; }
.ef-options-list { max-height: 230px; margin-top: 6px; overflow-y: auto; }
.ef-options-list p { margin: 6px 6px 2px; color: #00698f; font-size: 0.85rem; font-weight: 700; }
.ef-options-list button { display: block; width: 100%; min-height: 44px; padding: 6px 10px; border: 0; border-radius: 10px; background: none; color: #1f2937; text-align: start; }
.ef-options-list button:is(:hover, [aria-pressed="true"]) { background: #dcebf1; }
.ef-options-list small { display: block; color: #475569; }

.ef-more { margin-bottom: 14px; border-block: 1px solid #e2e8f0; }
.ef-more summary { display: flex; align-items: center; min-height: 48px; color: #00698f; font-weight: 700; cursor: pointer; }
.ef-more summary::before { content: "+"; width: 24px; font-size: 1.3rem; }
.ef-more[open] summary::before { content: "–"; }
.ef-colors { display: flex; flex-wrap: wrap; gap: 6px; }
.ef-colors button { width: 44px; height: 44px; border: 6px solid #fff; border-radius: 50%; background: var(--c); }
.ef-colors button[aria-pressed="true"] { box-shadow: 0 0 0 3px #1f2937; }
.ef-colors input { width: 44px; height: 44px; padding: 4px; border: 1px solid #94a3b8; border-radius: 12px; background: #fff; }

.ef-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.ef-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; padding: 6px 20px; border: 1px solid #00698f; border-radius: 12px; background: #00698f; color: #fff; font-weight: 700; text-decoration: none; }
.ef-btn:hover { background: #005473; color: #fff; }
.ef-btn:disabled { opacity: 0.6; }
.ef-quiet, .ef-quiet:hover { background: #fff; color: #00698f; }
.ef-announcement { margin-bottom: 14px; padding: 14px; border-radius: 12px; background: #e7f6ec; color: #14321f; line-height: 1.7; text-align: start; white-space: pre-wrap; overflow-wrap: anywhere; user-select: all; }

@media (max-width: 480px) {
  .ef { padding: 16px; }
  .ef-when { grid-template-columns: 1fr 1fr; }
  .ef-date { grid-column: 1 / -1; }
}
</style>
