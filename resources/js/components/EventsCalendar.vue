<template>
  <div class="calendar-app-wrapper" :dir="isRtl ? 'rtl' : 'ltr'">
    <div class="calendar-card">
      <div class="calendar-header">
        <div class="nav-controls">
          <button type="button" class="btn-nav" :aria-label="stepLabels.prev" @click="move(-1)">
            <svg class="nav-icon" :class="{ 'rotate-180': isRtl }" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
            </svg>
          </button>
          <button type="button" class="btn-today" @click="goToday">{{ isRtl ? 'اليوم' : 'Today' }}</button>
          <button type="button" class="btn-nav" :aria-label="stepLabels.next" @click="move(1)">
            <svg class="nav-icon" :class="{ 'rotate-180': isRtl }" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
          </button>
        </div>

        <h2 ref="periodTitle" class="period-title" aria-live="polite" tabindex="-1">{{ currentPeriodLabel }}</h2>

        <div v-if="availableViews.length > 1 || canAdd" class="header-actions">
          <div v-if="availableViews.length > 1" class="view-switcher" role="group" :aria-label="isRtl ? 'طريقة العرض' : 'View'">
            <button
              v-for="v in availableViews"
              :key="v.id"
              type="button"
              class="view-btn"
              :class="{ active: activeView === v.id }"
              :aria-pressed="activeView === v.id"
              @click="currentView = v.id"
            >
              {{ isRtl ? v.labelAr : v.labelEn }}
            </button>
          </div>

          <button v-if="canAdd" type="button" class="btn-add-event" @click="openCreateModal(isPhone ? selectedDate : null)">
            <svg class="add-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
            </svg>
            <span>{{ isRtl ? 'إضافة حدث' : 'Add Event' }}</span>
          </button>
        </div>
      </div>

      <p v-if="failed" class="load-error" role="alert">
        {{ isRtl ? 'تعذر تحميل المواعيد.' : 'The dates could not be loaded.' }}
        <button type="button" @click="loadEvents(true)">{{ isRtl ? 'إعادة المحاولة' : 'Try again' }}</button>
      </p>

      <!-- MONTH ON A PHONE: dots on the days, and the chosen day's events below -->
      <div v-if="activeView === 'month' && isPhone">
        <div class="phone-grid phone-weekdays" aria-hidden="true">
          <span v-for="(dayName, idx) in weekdayNames" :key="idx">{{ dayName }}</span>
        </div>
        <div class="phone-grid" @touchstart.passive="swipeStart" @touchend.passive="swipeEnd">
          <button
            v-for="cell in monthCells"
            :key="cell.dateStr"
            type="button"
            class="phone-day"
            :class="{ 'other-month': !cell.isCurrentMonth, 'is-today': cell.isToday }"
            :aria-pressed="cell.dateStr === selectedDate"
            :aria-current="cell.isToday ? 'date' : null"
            :aria-label="dayLabel(cell)"
            @click="selectDay(cell.dateStr)"
          >
            <span class="phone-num">{{ cell.dayNum }}</span>
            <span class="phone-dots">
              <i v-for="(ev, idx) in cell.events.slice(0, 3)" :key="idx" :style="{ backgroundColor: ev.color || '#00698f' }"></i>
            </span>
          </button>
        </div>

        <div class="phone-list">
          <h3 aria-live="polite">{{ longDate(selectedDate) }}</h3>
          <calendar-event-row
            v-for="ev in dayViewEvents"
            :key="ev.id + ev.start"
            :event="ev"
            :when="timeRange(ev)"
            :place="placeLabel(ev)"
            @open="openViewModal"
          />
          <div v-if="dayViewEvents.length === 0 && !loading" class="empty-state">
            <p>{{ isRtl ? 'لا توجد مواعيد في هذا اليوم' : 'Nothing on this day' }}</p>
            <button v-if="nextBusyDate" type="button" class="btn-today" @click="selectDay(nextBusyDate)">
              {{ isRtl ? 'التالي:' : 'Next:' }} {{ longDate(nextBusyDate) }}
            </button>
          </div>
        </div>
      </div>

      <!-- MONTH -->
      <div v-else-if="activeView === 'month'" class="month-view-container">
        <div class="weekday-header-grid">
          <div v-for="(dayName, idx) in weekdayNames" :key="idx" class="weekday-cell">{{ dayName }}</div>
        </div>
        <div class="month-days-grid">
          <div
            v-for="cell in monthCells"
            :key="cell.dateStr"
            class="day-cell"
            :class="{ 'other-month': !cell.isCurrentMonth, 'is-today': cell.isToday, 'can-add': canAdd }"
            @click="onCellClick(cell.dateStr)"
          >
            <div class="cell-top">
              <span class="day-number" :class="{ 'today-badge': cell.isToday }" :aria-current="cell.isToday ? 'date' : null">{{ cell.dayNum }}</span>
              <button v-if="canAdd" type="button" class="cell-add-plus" :aria-label="(isRtl ? 'إضافة حدث: ' : 'Add event: ') + longDate(cell.dateStr)" @click.stop="openCreateModal(cell.dateStr)">+</button>
            </div>
            <div class="cell-events-list">
              <button
                v-for="ev in cell.shown"
                :key="ev.id + ev.start"
                type="button"
                class="event-pill"
                :style="{ '--ev-color': ev.color || '#00698f' }"
                :title="ev.title"
                :aria-label="`${ev.title}، ${longDate(cell.dateStr)}، ${timeRange(ev)}`"
                @click.stop="openViewModal(ev)"
              >
                <span v-if="ev.is_featured" class="featured-star" aria-hidden="true">★</span>{{ ev.title }}
              </button>
              <button v-if="cell.more" type="button" class="more-pill" :aria-label="`${isRtl ? 'عرض كل مواعيد' : 'Show all events on'} ${longDate(cell.dateStr)}`" @click.stop="openDay(cell.dateStr)">
                {{ isRtl ? `+${cell.more} أخرى` : `+${cell.more} more` }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- WEEK -->
      <div v-else-if="activeView === 'week'" class="week-view-container">
        <div
          v-for="wDay in weekDays"
          :key="wDay.dateStr"
          class="week-day-column"
          :class="{ 'can-add': canAdd }"
          @click="onCellClick(wDay.dateStr)"
        >
          <div class="week-header-cell">
            <div class="week-day-name">{{ wDay.dayName }}</div>
            <div class="week-day-num" :class="{ 'today-text': wDay.isToday }" :aria-current="wDay.isToday ? 'date' : null">{{ wDay.dayNum }}</div>
          </div>
          <button
            v-for="ev in wDay.events"
            :key="ev.id + ev.start"
            type="button"
            class="week-event-card"
            :style="{ '--ev-color': ev.color || '#00698f' }"
            @click.stop="openViewModal(ev)"
          >
            <span class="event-card-title">{{ ev.title }}</span>
            <span class="event-card-time">{{ timeRange(ev) }}</span>
          </button>
        </div>
      </div>

      <!-- DAY -->
      <div v-else-if="activeView === 'day'" class="day-view-container">
        <calendar-event-row
          v-for="ev in dayViewEvents"
          :key="ev.id + ev.start"
          :event="ev"
          :when="timeRange(ev)"
          :place="placeLabel(ev)"
          @open="openViewModal"
        />
        <p v-if="dayViewEvents.length === 0 && !loading" class="empty-state">{{ isRtl ? 'لا توجد مواعيد في هذا اليوم' : 'Nothing on this day' }}</p>
      </div>

      <!-- LIST: this month's events, for the admin calendar -->
      <div v-else class="day-view-container">
        <calendar-event-row
          v-for="ev in monthEvents"
          :key="ev.id + ev.start"
          :event="ev"
          :when="`${longDate(ev.start.slice(0, 10))} · ${timeRange(ev)}`"
          :place="placeLabel(ev)"
          @open="openViewModal"
        />
        <p v-if="monthEvents.length === 0 && !loading" class="empty-state">{{ isRtl ? 'لا توجد مواعيد في هذا الشهر' : 'Nothing this month' }}</p>
      </div>
    </div>

    <!-- EVENT WINDOW -->
    <dialog ref="viewDialog" class="cal-dialog" aria-labelledby="calEventTitle" @close="activeViewModal = false" @mousedown.self="activeViewModal = false">
      <div v-if="activeEvent" class="modal-card">
        <button type="button" class="modal-close-btn" :aria-label="isRtl ? 'إغلاق' : 'Close'" @click="activeViewModal = false">✕</button>

        <div class="modal-header-row">
          <div class="modal-color-strip" :style="{ backgroundColor: activeEvent.color || '#00698f' }"></div>
          <div>
            <h3 id="calEventTitle" class="modal-event-title"><bdi>{{ activeEvent.title }}</bdi></h3>
            <div class="modal-badges-row">
              <span v-if="canManage && activeEvent.is_hero" class="hero-text">{{ isRtl ? 'الحدث الرئيسي (الصفحة الرئيسية)' : 'Homepage Hero Banner' }}</span>
              <span v-if="activeEvent.is_featured" class="featured-text">★ {{ isRtl ? 'حدث مميز' : 'Featured Event' }}</span>
            </div>
          </div>
        </div>

        <dl class="modal-body-content">
          <div class="info-row">
            <dt class="info-label">{{ isRtl ? 'الموعد' : 'When' }}</dt>
            <dd class="info-val">{{ longDate(activeEvent.start.slice(0, 10)) }}<br>{{ timeRange(activeEvent) }}</dd>
          </div>
          <div v-if="activeEvent.repeat_label" class="info-row">
            <dt class="info-label">{{ isRtl ? 'التكرار' : 'Repeats' }}</dt>
            <dd class="info-val">{{ activeEvent.repeat_label }}</dd>
          </div>
          <div class="info-row">
            <dt class="info-label">{{ isRtl ? 'المكان' : 'Where' }}</dt>
            <dd class="info-val"><bdi>{{ placeLabel(activeEvent) }}</bdi></dd>
          </div>
          <div v-if="activeEvent.organizer" class="info-row">
            <dt class="info-label">{{ isRtl ? 'المنظم' : 'Organizer' }}</dt>
            <dd class="info-val"><bdi>{{ activeEvent.organizer }}</bdi></dd>
          </div>
        </dl>
        <p v-if="activeEvent.description" class="info-desc-box" dir="auto">{{ activeEvent.description }}</p>

        <div class="modal-footer-actions">
          <a v-if="getLocationInfo(activeEvent).is_link" :href="getLocationInfo(activeEvent).url" target="_blank" rel="noopener noreferrer" class="btn-submit">{{ getLocationInfo(activeEvent).label }}</a>
          <a :href="eventPageUrl(activeEvent)" class="btn-edit">{{ isRtl ? 'صفحة الحدث والمشاركة' : 'Event page and sharing' }}</a>
          <button v-if="canEditActiveEvent" type="button" class="btn-edit" @click="openEditModal(activeEvent)">{{ isRtl ? 'تعديل' : 'Edit' }}</button>
          <button v-if="canEditActiveEvent" type="button" class="btn-delete" @click="deleteActiveEvent()">{{ isRtl ? 'حذف' : 'Delete' }}</button>
        </div>
      </div>
    </dialog>

    <!-- CREATE / EDIT FORM MODAL -->
    <!-- A click outside does not close it, so nobody loses what they typed -->
    <dialog ref="formDialog" class="cal-dialog cal-dialog-lg" aria-labelledby="calFormTitle" @close="activeFormModal = false">
      <div v-if="activeFormModal" class="modal-card">
        <button type="button" class="modal-close-btn" :aria-label="isRtl ? 'إغلاق' : 'Close'" @click="activeFormModal = false">✕</button>

        <h3 id="calFormTitle" class="form-title">
          {{ form.id ? (isRtl ? 'تعديل الحدث' : 'Edit Event') : (isRtl ? 'إضافة حدث جديد' : 'Add New Event') }}
        </h3>

        <form @submit.prevent="saveForm" class="calendar-form">
          <p v-if="form.id && originalRecurrence !== 'once'" class="series-note">
            🔄 {{ isRtl ? 'هذا حدث متكرر: تنطبق التعديلات على جميع مواعيده.' : 'This event repeats: changes apply to every date in the series.' }}
          </p>

          <div class="form-group">
            <label class="form-label">{{ isRtl ? 'العنوان' : 'Title' }} *</label>
            <input v-model="form.title" type="text" required autofocus class="form-control" :aria-label="isRtl ? 'العنوان' : 'Title'" />
          </div>

          <div class="form-grid-2">
            <div class="form-group">
              <label class="form-label">{{ isRtl ? 'تاريخ ووقت البدء' : 'Start Date & Time' }} *</label>
              <input v-model="form.start" type="datetime-local" required class="form-control" />
            </div>

            <div class="form-group">
              <label class="form-label">{{ isRtl ? 'تاريخ ووقت الانتهاء' : 'End Date & Time' }} *</label>
              <input v-model="form.end" type="datetime-local" required class="form-control" />
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">{{ isRtl ? 'الوصف' : 'Description' }}</label>
            <textarea v-model="form.description" rows="3" class="form-control"></textarea>
          </div>

          <div class="form-grid-2">
            <div class="form-group combobox-group" ref="organizerCombobox">
              <label class="form-label">{{ isRtl ? 'المنظم' : 'Organizer' }} *</label>
              <div class="combobox-wrapper">
                <button
                  type="button"
                  class="form-control combobox-trigger"
                  :class="{ 'is-placeholder': !form.organizer }"
                  @click="toggleOrganizerDropdown"
                >
                  <span class="combobox-selected-text">
                    {{ form.organizer || (isRtl ? 'اختر الجهة المنظمة...' : 'Select Organizer...') }}
                  </span>
                  <span class="combobox-chevron">▾</span>
                </button>
                <input
                  type="text"
                  :value="form.organizer"
                  required
                  tabindex="-1"
                  class="combobox-hidden-required"
                  @invalid="organizerDropdownOpen = true"
                />

                <div v-if="organizerDropdownOpen" class="combobox-dropdown">
                  <div class="combobox-search-box">
                    <input
                      ref="organizerSearchInput"
                      v-model="organizerSearchQuery"
                      type="text"
                      class="combobox-search-input"
                      :placeholder="isRtl ? 'ابحث عن لجنة أو مجموعة عمل أو منطقة...' : 'Search committee, workgroup, or service body...'"
                      @keydown.esc.stop.prevent="organizerDropdownOpen = false"
                    />
                  </div>
                  <div class="combobox-options-list">
                    <template v-for="group in filteredOrganizerGroups" :key="group.key">
                      <div v-if="group.options.length > 0" class="combobox-optgroup">
                        <div class="combobox-optgroup-label">{{ group.label }}</div>
                        <button
                          v-for="opt in group.options"
                          :key="opt.value"
                          type="button"
                          class="combobox-option"
                          :class="{ active: form.organizer === opt.value || form.organizer === opt.ar_name || form.organizer === opt.en_name }"
                          @click="selectOrganizer(opt.value)"
                        >
                          <span class="opt-primary">{{ opt.label }}</span>
                          <span v-if="opt.secondary" class="opt-secondary">{{ opt.secondary }}</span>
                        </button>
                      </div>
                    </template>
                    <div v-if="filteredOrganizerGroups.every(g => g.options.length === 0)" class="combobox-empty">
                      {{ isRtl ? 'لا توجد نتائج مطابقة' : 'No matching organizers found' }}
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">{{ isRtl ? 'الموقع' : 'Location' }}</label>
              <input
                v-model="form.location"
                type="text"
                class="form-control"
                :placeholder="isRtl ? 'عنوان أو رابط زووم / خرائط جوجل' : 'Address, Zoom link, or Google Maps URL'"
              />
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">{{ isRtl ? 'لون الحدث' : 'Event Color' }}</label>
            <div class="color-picker-row">
              <button
                v-for="c in colorPresets"
                :key="c"
                @click.prevent="form.color = c"
                type="button"
                class="color-swatch"
                :class="{ active: form.color === c }"
                :style="{ backgroundColor: c }"
              ></button>
              <input v-model="form.color" type="color" class="color-native-input" />
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">{{ isRtl ? 'نمط التكرار' : 'Recurrence' }}</label>
            <select v-model="formRecurrenceSelect" class="form-control">
              <option value="once">{{ isRtl ? 'مرة واحدة' : 'Once' }}</option>
              <option value="weekly">{{ isRtl ? 'أسبوعياً' : 'Weekly' }}</option>
              <option value="monthly">{{ isRtl ? 'شهرياً' : 'Monthly' }}</option>
              <option value="every_two_months">{{ isRtl ? 'كل شهرين' : 'Every Two Months' }}</option>
              <option value="1st">{{ isRtl ? 'الأسبوع الأول' : '1st Week' }}</option>
              <option value="2nd">{{ isRtl ? 'الأسبوع الثاني' : '2nd Week' }}</option>
              <option value="3rd">{{ isRtl ? 'الأسبوع الثالث' : '3rd Week' }}</option>
              <option value="4th">{{ isRtl ? 'الأسبوع الرابع' : '4th Week' }}</option>
              <option value="last">{{ isRtl ? 'الأسبوع الأخير' : 'Last Week' }}</option>
            </select>
          </div>

          <div class="form-checkbox-row">
            <input v-model="form.is_featured" type="checkbox" id="is_featured_cb" class="form-checkbox" />
            <label for="is_featured_cb" class="checkbox-label">{{ isRtl ? 'حدث مميز (يظهر في المقدمة)' : 'Featured Event' }}</label>
          </div>

          <div v-if="canManage" class="form-checkbox-row hero-checkbox-row">
            <input v-model="form.is_hero" type="checkbox" id="is_hero_cb" class="form-checkbox" />
            <label for="is_hero_cb" class="checkbox-label hero-checkbox-label">
              🏛️ {{ isRtl ? 'عرض كحدث رئيسي في الصفحة الرئيسية (Hero Banner - يستبدل الحدث الحالي)' : 'Display as Homepage Hero Banner (replaces current hero event)' }}
            </label>
          </div>

          <div class="modal-footer-actions">
            <button @click="activeFormModal = false" type="button" class="btn-edit">
              {{ isRtl ? 'إلغاء' : 'Cancel' }}
            </button>

            <button type="submit" :disabled="saving" class="btn-submit">
              {{ saving ? (isRtl ? 'جارٍ الحفظ...' : 'Saving...') : (isRtl ? 'حفظ الحدث' : 'Save Event') }}
            </button>
          </div>
        </form>
      </div>
    </dialog>
  </div>
</template>

<script>
import CalendarEventRow from './CalendarEventRow.vue';

const PHONE = '(max-width: 767px)';
const VIEWS = [
  { id: 'month', labelEn: 'Month', labelAr: 'شهري' },
  { id: 'week', labelEn: 'Week', labelAr: 'أسبوعي' },
  { id: 'day', labelEn: 'Day', labelAr: 'يومي' },
  { id: 'list', labelEn: 'List', labelAr: 'قائمة' }
];

export default {
  name: 'EventsCalendar',
  components: { CalendarEventRow },
  props: {
    initialEvents: {
      type: Array,
      default: () => []
    },
    fetchUrl: {
      type: String,
      default: '/web-calendar-events'
    },
    storeUrl: {
      type: String,
      default: '/web-calendar-events'
    },
    canManage: {
      type: Boolean,
      default: false
    },
    canCreate: {
      type: Boolean,
      default: false
    },
    withList: {
      type: Boolean,
      default: false
    },
    currentUserId: {
      type: [Number, String],
      default: null
    },
    locale: {
      type: String,
      default: 'ar'
    },
    csrfToken: {
      type: String,
      default: ''
    },
    organizerGroups: {
      type: Array,
      default: () => []
    },
    defaultOrganizer: {
      type: String,
      default: ''
    }
  },
  data() {
    return {
      currentView: 'month',
      currentDate: new Date(),
      events: [],
      loaded: null,
      loading: false,
      failed: false,
      isPhone: window.matchMedia(PHONE).matches,
      touchFrom: null,
      activeViewModal: false,
      activeFormModal: false,
      activeEvent: null,
      saving: false,
      organizerDropdownOpen: false,
      organizerSearchQuery: '',
      colorPresets: ['#00698f', '#28a745', '#dc3545', '#fd7e14', '#6f42c1', '#17a2b8'],
      formRecurrenceSelect: 'once',
      originalRecurrence: 'once',
      form: {
        id: null,
        title: '',
        start: '',
        end: '',
        description: '',
        color: '#00698f',
        organizer: '',
        location: '',
        recurrence: ['once'],
        is_featured: false,
        is_hero: false
      }
    };
  },
  computed: {
    canEditActiveEvent() {
      if (!this.activeEvent) return false;
      if (this.canManage) return true;
      if (this.canCreate && this.currentUserId && this.activeEvent.user_id && Number(this.activeEvent.user_id) === Number(this.currentUserId)) {
        return true;
      }
      return false;
    },
    canAdd() {
      return this.canCreate || this.canManage;
    },
    availableViews() {
      // A phone shows the month with the day's events under it, so week and day add nothing there
      return VIEWS.filter(v => v.id === 'month' || (v.id === 'list' ? this.withList : !this.isPhone));
    },
    activeView() {
      return this.availableViews.some(v => v.id === this.currentView) ? this.currentView : 'month';
    },
    stepLabels() {
      const unit = { week: ['week', 'الأسبوع'], day: ['day', 'اليوم'] }[this.activeView] || ['month', 'الشهر'];
      return this.isRtl
        ? { prev: `${unit[1]} السابق`, next: `${unit[1]} التالي` }
        : { prev: `Previous ${unit[0]}`, next: `Next ${unit[0]}` };
    },
    selectedDate() {
      return this.formatDateISO(this.currentDate);
    },
    eventsByDate() {
      const days = {};
      [...this.events]
        .filter(ev => ev.start)
        .sort((a, b) => a.start.slice(0, 19).localeCompare(b.start.slice(0, 19)))
        .forEach(ev => this.datesOf(ev).forEach(date => (days[date] ||= []).push(ev)));
      return days;
    },
    nextBusyDate() {
      return Object.keys(this.eventsByDate).sort().find(date => date > this.selectedDate) || null;
    },
    monthEvents() {
      const month = this.selectedDate.slice(0, 7);
      return this.events
        .filter(ev => ev.start && ev.start.startsWith(month))
        .sort((a, b) => a.start.localeCompare(b.start));
    },
    isRtl() {
      return this.locale === 'ar';
    },
    weekdayNames() {
      return this.isRtl
        ? ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']
        : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    },
    currentPeriodLabel() {
      if (this.activeView === 'day') return this.longDate(this.selectedDate);
      if (this.activeView === 'week') {
        const [first, last] = [this.weekDays[0].dateStr, this.weekDays[6].dateStr];
        return `${this.format(first, { day: 'numeric', month: 'short' })} – ${this.format(last, { day: 'numeric', month: 'short', year: 'numeric' })}`;
      }
      return this.format(this.selectedDate, { month: 'long', year: 'numeric' });
    },
    monthCells() {
      const year = this.currentDate.getFullYear();
      const month = this.currentDate.getMonth();
      
      const firstDayOfMonth = new Date(year, month, 1);
      const lastDayOfMonth = new Date(year, month + 1, 0);

      const startDayOfWeek = firstDayOfMonth.getDay();
      const daysInMonth = lastDayOfMonth.getDate();

      const cells = [];
      const todayStr = this.formatDateISO(new Date());

      // Previous month
      const prevMonthLastDay = new Date(year, month, 0).getDate();
      for (let i = startDayOfWeek - 1; i >= 0; i--) {
        const dNum = prevMonthLastDay - i;
        const d = new Date(year, month - 1, dNum);
        const dateStr = this.formatDateISO(d);
        cells.push({
          dateStr,
          dayNum: dNum,
          isCurrentMonth: false,
          isToday: dateStr === todayStr,
          events: this.getEventsForDate(dateStr)
        });
      }

      // Current month
      for (let dNum = 1; dNum <= daysInMonth; dNum++) {
        const d = new Date(year, month, dNum);
        const dateStr = this.formatDateISO(d);
        cells.push({
          dateStr,
          dayNum: dNum,
          isCurrentMonth: true,
          isToday: dateStr === todayStr,
          events: this.getEventsForDate(dateStr)
        });
      }

      // Next month padding to fill grid
      const totalCells = cells.length > 35 ? 42 : 35;
      const remaining = totalCells - cells.length;
      for (let dNum = 1; dNum <= remaining; dNum++) {
        const d = new Date(year, month + 1, dNum);
        const dateStr = this.formatDateISO(d);
        cells.push({
          dateStr,
          dayNum: dNum,
          isCurrentMonth: false,
          isToday: dateStr === todayStr,
          events: this.getEventsForDate(dateStr)
        });
      }

      return cells.map(cell => {
        // Three fit; with more, two and "+n more"
        const shown = cell.events.length > 3 ? cell.events.slice(0, 2) : cell.events;
        return { ...cell, shown, more: cell.events.length - shown.length };
      });
    },
    weekDays() {
      const startOfWeek = new Date(this.currentDate);
      const day = startOfWeek.getDay();
      startOfWeek.setDate(startOfWeek.getDate() - day);

      const days = [];
      const todayStr = this.formatDateISO(new Date());

      for (let i = 0; i < 7; i++) {
        const d = new Date(startOfWeek);
        d.setDate(d.getDate() + i);
        const dateStr = this.formatDateISO(d);
        days.push({
          dateStr,
          dayNum: d.getDate(),
          dayName: this.weekdayNames[i],
          isToday: dateStr === todayStr,
          events: this.getEventsForDate(dateStr)
        });
      }
      return days;
    },
    dayViewEvents() {
      const dateStr = this.formatDateISO(this.currentDate);
      return this.getEventsForDate(dateStr);
    },
    filteredOrganizerGroups() {
      const q = (this.organizerSearchQuery || '').trim().toLowerCase();
      if (!q) return this.organizerGroups;
      return this.organizerGroups.map(group => ({
        ...group,
        options: (group.options || []).filter(opt => {
          const haystack = `${opt.label || ''} ${opt.ar_name || ''} ${opt.en_name || ''} ${opt.search_text || ''}`.toLowerCase();
          return haystack.includes(q);
        })
      }));
    }
  },
  watch: {
    formRecurrenceSelect(val) {
      this.form.recurrence = [val];
    },
    currentDate() {
      this.loadEvents();
    },
    activeViewModal(open) {
      this.toggleDialog('viewDialog', open);
    },
    activeFormModal(open) {
      this.toggleDialog('formDialog', open);
    }
  },
  mounted() {
    if (this.initialEvents && this.initialEvents.length > 0) {
      this.events = this.initialEvents;
    }
    this.loadEvents();
    document.addEventListener('click', this.handleOutsideComboboxClick);
    this.phoneQuery = window.matchMedia(PHONE);
    this.phoneQuery.addEventListener('change', this.onPhoneChange);
  },
  beforeUnmount() {
    document.removeEventListener('click', this.handleOutsideComboboxClick);
    this.phoneQuery.removeEventListener('change', this.onPhoneChange);
  },
  methods: {
    onPhoneChange(e) {
      this.isPhone = e.matches;
    },
    // Native dialogs keep Tab inside, close with Esc and give focus back to what opened them
    async toggleDialog(name, open) {
      await this.$nextTick();
      const dialog = this.$refs[name];
      if (open && !dialog.open) dialog.showModal();
      if (!open && dialog.open) dialog.close();
    },
    handleOutsideComboboxClick(e) {
      if (this.organizerDropdownOpen && this.$refs.organizerCombobox && !this.$refs.organizerCombobox.contains(e.target)) {
        this.organizerDropdownOpen = false;
      }
    },
    toggleOrganizerDropdown() {
      this.organizerDropdownOpen = !this.organizerDropdownOpen;
      if (this.organizerDropdownOpen) {
        this.organizerSearchQuery = '';
        this.$nextTick(() => {
          if (this.$refs.organizerSearchInput) {
            this.$refs.organizerSearchInput.focus();
          }
        });
      }
    },
    selectOrganizer(val) {
      this.form.organizer = val;
      this.organizerDropdownOpen = false;
      this.organizerSearchQuery = '';
    },
    getLocationInfo(ev) {
      if (!ev) return { type: 'empty', is_link: false, url: null, label: '' };
      if (ev.location_info && typeof ev.location_info === 'object') {
        return ev.location_info;
      }
      const loc = (ev.location || '').trim();
      if (!loc) return { type: 'empty', is_link: false, url: null, label: '' };

      let url = null;
      const httpMatch = loc.match(/https?:\/\/[^\s"'<>]+/i);
      if (httpMatch) {
        url = httpMatch[0];
      } else {
        const bareMatch = loc.match(/^(?:www\.|(?:[\w-]+\.)*zoom\.us\/|maps\.app\.goo\.gl\/|(?:www\.)?google\.[a-z.]+\/maps|goo\.gl\/maps|maps\.google\.[a-z.]+\/|maps\.apple\.com\/|waze\.com\/)[^\s"'<>]*/i);
        if (bareMatch) {
          url = 'https://' + bareMatch[0];
        }
      }

      if (url) {
        if (/zoom\.us/i.test(url)) {
          return {
            type: 'zoom',
            is_link: true,
            url,
            label: this.isRtl ? 'انضم لاجتماع زووم' : 'Join Zoom Meeting'
          };
        }
        if (/(maps\.app\.goo\.gl|google\.[a-z.]+\/maps|maps\.google\.[a-z.]+|goo\.gl\/maps|maps\.apple\.com|waze\.com)/i.test(url)) {
          return {
            type: 'map',
            is_link: true,
            url,
            label: this.isRtl ? 'عرض على الخريطة' : 'View on Map'
          };
        }
        return {
          type: 'link',
          is_link: true,
          url,
          label: this.isRtl ? 'فتح رابط الموقع' : 'Open Location Link'
        };
      }

      return {
        type: 'text',
        is_link: false,
        url: null,
        label: loc
      };
    },
    async loadEvents(force = false) {
      const [year, month] = [this.currentDate.getFullYear(), this.currentDate.getMonth()];
      const need = { from: this.formatDateISO(new Date(year, month, -6)), to: this.formatDateISO(new Date(year, month + 1, 14)) };
      if (!force && this.loaded && this.loaded.from <= need.from && this.loaded.to >= need.to) return;

      // A few months around the one on screen, so most steps need no request
      const range = { from: this.formatDateISO(new Date(year, month - 2, 1)), to: this.formatDateISO(new Date(year, month + 5, 0)) };
      const request = (this.lastRequest = Symbol('load'));
      this.loading = true;
      this.failed = false;
      try {
        const delimiter = this.fetchUrl.includes('?') ? '&' : '?';
        const res = await fetch(`${this.fetchUrl}${delimiter}start=${range.from}T00:00:00&end=${range.to}T23:59:59`, {
          headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const json = await res.json();
        // A newer request has taken over
        if (request !== this.lastRequest) return;
        this.events = json.data || json;
        this.loaded = range;
      } catch (err) {
        if (request !== this.lastRequest) return;
        console.error('Failed loading events', err);
        this.failed = true;
      } finally {
        if (request === this.lastRequest) this.loading = false;
      }
    },
    getEventsForDate(dateStr) {
      return this.eventsByDate[dateStr] || [];
    },
    // Every day a convention covers. One that only runs past midnight stays on its first day.
    datesOf(ev) {
      const first = ev.start.slice(0, 10);
      const last = (ev.end || ev.start).slice(0, 10);
      const dates = [first];
      if (new Date(ev.end) - new Date(ev.start) < 24 * 3600 * 1000) return dates;
      const day = new Date(`${first}T12:00:00`);
      while (dates.length < 31) {
        day.setDate(day.getDate() + 1);
        const date = this.formatDateISO(day);
        if (date > last || (date === last && ev.end.slice(11, 16) === '00:00')) break;
        dates.push(date);
      }
      return dates;
    },
    eventPageUrl(ev) {
      const repeats = Array.isArray(ev.recurrence) && ev.recurrence.length > 0 && !ev.recurrence.includes('once');
      return `/${this.locale}/events/${ev.id}${repeats ? '/' + ev.start.slice(0, 10) : ''}`;
    },
    formatDateISO(date) {
      const y = date.getFullYear();
      const m = String(date.getMonth() + 1).padStart(2, '0');
      const d = String(date.getDate()).padStart(2, '0');
      return `${y}-${m}-${d}`;
    },
    // The text is already Cairo time: read it as it is, whatever zone the browser is in
    format(dateStr, options) {
      const text = dateStr.length === 10 ? `${dateStr}T12:00:00` : dateStr.slice(0, 19);
      return new Date(text).toLocaleString(this.isRtl ? 'ar-EG-u-nu-latn' : (options.hour ? 'en-US' : 'en-GB'), options);
    },
    longDate(dateStr) {
      return this.format(dateStr, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    },
    timeRange(ev) {
      const time = { hour: 'numeric', minute: '2-digit', hour12: true };
      const range = `${this.format(ev.start, time)} – ${this.format(ev.end, time)}`;
      if (this.datesOf(ev).length === 1) return range;
      return `${range} (${this.isRtl ? 'حتى' : 'until'} ${this.format(ev.end, { day: 'numeric', month: 'long' })})`;
    },
    placeLabel(ev) {
      const info = this.getLocationInfo(ev);
      const labels = {
        zoom: ['أونلاين عبر زووم', 'Online on Zoom'],
        map: ['المكان على الخريطة', 'See the map for the place'],
        link: ['المكان في الرابط', 'See the link for the place'],
        empty: ['يُعلن المكان لاحقًا', 'Place to be announced']
      }[info.type];
      return labels ? labels[this.isRtl ? 0 : 1] : ev.location;
    },
    dayLabel(cell) {
      const count = cell.events.length;
      if (!count) return this.longDate(cell.dateStr);
      return `${this.longDate(cell.dateStr)}${this.isRtl ? `، عدد المواعيد: ${count}` : `, ${count} ${count === 1 ? 'event' : 'events'}`}`;
    },
    move(step) {
      const d = new Date(this.currentDate);
      if (this.activeView === 'week') {
        d.setDate(d.getDate() + step * 7);
      } else if (this.activeView === 'day') {
        d.setDate(d.getDate() + step);
      } else {
        // To the 1st, or to today in this month: the 31st has no match in a shorter month
        d.setDate(1);
        d.setMonth(d.getMonth() + step);
        const today = new Date();
        if (d.getMonth() === today.getMonth() && d.getFullYear() === today.getFullYear()) d.setDate(today.getDate());
      }
      this.currentDate = d;
    },
    goToday() {
      this.currentDate = new Date();
    },
    selectDay(dateStr) {
      this.currentDate = new Date(`${dateStr}T12:00:00`);
    },
    openDay(dateStr) {
      this.selectDay(dateStr);
      this.currentView = 'day';
      this.$nextTick(() => this.$refs.periodTitle.focus());
    },
    swipeStart(e) {
      this.touchFrom = e.touches.length === 1 ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null;
    },
    swipeEnd(e) {
      if (!this.touchFrom) return;
      const x = e.changedTouches[0].clientX - this.touchFrom.x;
      const y = e.changedTouches[0].clientY - this.touchFrom.y;
      this.touchFrom = null;
      // Pages turn the way the language reads
      if (Math.abs(x) > 60 && Math.abs(y) < 40) this.move((x < 0) === this.isRtl ? -1 : 1);
    },
    onCellClick(dateStr) {
      if (this.canAdd) this.openCreateModal(dateStr);
    },
    openViewModal(ev) {
      this.activeEvent = ev;
      this.activeViewModal = true;
    },
    openCreateModal(dateStr = null) {
      const dStr = dateStr || this.formatDateISO(new Date());
      this.organizerDropdownOpen = false;
      this.organizerSearchQuery = '';
      this.form = {
        id: null,
        title: '',
        start: `${dStr}T09:00`,
        end: `${dStr}T10:00`,
        description: '',
        color: '#00698f',
        organizer: this.defaultOrganizer || '',
        location: '',
        recurrence: ['once'],
        is_featured: false,
        is_hero: false
      };
      this.formRecurrenceSelect = 'once';
      this.activeFormModal = true;
    },
    openEditModal(ev) {
      this.activeViewModal = false;
      this.organizerDropdownOpen = false;
      this.organizerSearchQuery = '';
      // The series' own dates, not this occurrence's: saving those would move the
      // whole series. The text is already Cairo time, so cut it, don't convert it.
      const formatDTLocal = (str) => (str || '').slice(0, 16);

      this.form = {
        id: ev.id,
        title: ev.title,
        start: formatDTLocal(ev.series_start || ev.start),
        end: formatDTLocal(ev.series_end || ev.end),
        description: ev.description || '',
        color: ev.color || '#00698f',
        organizer: ev.organizer || this.defaultOrganizer || '',
        location: ev.location || '',
        recurrence: ev.recurrence || ['once'],
        is_featured: Boolean(ev.is_featured),
        is_hero: Boolean(ev.is_hero)
      };
      this.formRecurrenceSelect = (ev.recurrence && ev.recurrence[0]) ? ev.recurrence[0] : 'once';
      this.originalRecurrence = this.formRecurrenceSelect;
      this.activeFormModal = true;
    },
    async saveForm() {
      if (!this.form.organizer) {
        this.organizerDropdownOpen = true;
        return;
      }
      this.saving = true;
      try {
        const token = this.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const isEdit = Boolean(this.form.id);
        const url = isEdit ? `${this.storeUrl}/${this.form.id}` : this.storeUrl;
        const method = isEdit ? 'PUT' : 'POST';
        const payload = { ...this.form };
        // Leave the repeat pattern alone unless it was changed here
        if (isEdit && this.formRecurrenceSelect === this.originalRecurrence) {
          delete payload.recurrence;
        }

        const res = await fetch(url, {
          method,
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || ''
          },
          body: JSON.stringify(payload)
        });

        if (res.ok) {
          this.activeFormModal = false;
          await this.loadEvents(true);
        } else {
          const err = await res.json();
          alert(err.message || 'Error saving event');
        }
      } catch (err) {
        console.error('Save failed', err);
      } finally {
        this.saving = false;
      }
    },
    async deleteActiveEvent() {
      if (!this.activeEvent || !confirm(this.isRtl ? 'هل أنت متأكد من حذف هذا الحدث؟' : 'Are you sure you want to delete this event?')) return;
      
      try {
        const token = this.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const res = await fetch(`${this.storeUrl}/${this.activeEvent.id}`, {
          method: 'DELETE',
          headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token || ''
          }
        });

        if (res.ok) {
          this.activeViewModal = false;
          await this.loadEvents(true);
          this.$refs.periodTitle.focus();
        }
      } catch (err) {
        console.error('Delete failed', err);
      }
    }
  }
};
</script>

<style scoped>
/* Glassmorphism & Core Layout Styles */
.calendar-app-wrapper {
  width: 100%;
  font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
  color: #1f2937;
}

.calendar-card {
  background: #ffffff;
  border-radius: 1rem;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
  border: 1px solid #f3f4f6;
  padding: 1.5rem;
  min-height: 650px;
  display: flex;
  flex-direction: column;
}

/* Header */
.calendar-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding-bottom: 1.25rem;
  border-bottom: 1px solid #f3f4f6;
  margin-bottom: 1.25rem;
}

.nav-controls {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.btn-nav {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 38px;
  height: 38px;
  border-radius: 0.75rem;
  border: 1px solid #e5e7eb;
  background: #ffffff;
  cursor: pointer;
  transition: all 0.2s ease;
}

.btn-nav:hover {
  background: #f9fafb;
  border-color: #d1d5db;
  transform: translateY(-1px);
}

.nav-icon {
  width: 20px;
  height: 20px;
  color: #374151;
}

.rotate-180 {
  transform: rotate(180deg);
}

.btn-today {
  padding: 0.5rem 1rem;
  border-radius: 0.75rem;
  background: rgba(0, 105, 143, 0.1);
  color: #00698f;
  font-weight: 600;
  font-size: 0.875rem;
  border: 1px solid rgba(0, 105, 143, 0.2);
  cursor: pointer;
  transition: all 0.2s ease;
}

.btn-today:hover {
  background: rgba(0, 105, 143, 0.18);
}

.period-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: #111827;
  margin: 0;
  text-align: center;
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.view-switcher {
  display: inline-flex;
  padding: 3px;
  background: #f3f4f6;
  border-radius: 0.75rem;
}

.view-btn {
  padding: 0.375rem 0.75rem;
  border-radius: 0.5rem;
  font-size: 0.8125rem;
  font-weight: 500;
  border: none;
  background: transparent;
  color: #6b7280;
  cursor: pointer;
  transition: all 0.2s ease;
}

.view-btn.active {
  background: #ffffff;
  color: #111827;
  font-weight: 700;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
}

.btn-add-event {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 1rem;
  border-radius: 0.75rem;
  background: #00698f;
  color: #ffffff;
  font-weight: 600;
  font-size: 0.875rem;
  border: none;
  cursor: pointer;
  box-shadow: 0 4px 12px rgba(0, 105, 143, 0.3);
  transition: all 0.2s ease;
}

.btn-add-event:hover {
  opacity: 0.92;
  transform: translateY(-1px);
}

.add-icon {
  width: 16px;
  height: 16px;
}

.series-note {
  margin: 0 0 1rem;
  padding: 0.625rem 0.875rem;
  border-radius: 0.75rem;
  background: #f0f9ff;
  color: #075985;
  font-size: 0.875rem;
}

/* Month Grid */
.month-view-container, .week-view-container {
  border: 1px solid #e2e8f0;
  border-radius: 0.875rem;
  overflow: hidden;
}

.weekday-header-grid, .month-days-grid, .week-view-container, .phone-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
}

.weekday-header-grid {
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
  text-align: center;
  font-weight: 600;
  font-size: 0.875rem;
  color: #475569;
  padding: 0.625rem 0;
}

.day-cell {
  min-height: 116px;
  padding: 0.375rem;
  border-bottom: 1px solid #eef2f6;
  border-inline-end: 1px solid #eef2f6;
  background: #ffffff;
}

.can-add { cursor: pointer; }
.can-add:hover { background: #f0f9ff; }
.day-cell.other-month { background: #f8fafc; }
.day-cell.other-month .day-number:not(.today-badge) { color: #64748b; }
.day-cell.is-today { background: #eef7fa; }

.cell-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  min-height: 28px;
}

.day-number {
  display: inline-grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  font-size: 0.875rem;
  font-weight: 600;
  color: #1f2937;
}

.day-cell .day-number.today-badge { background: #00698f; color: #ffffff; }

.cell-add-plus {
  width: 28px;
  height: 28px;
  border: 0;
  border-radius: 8px;
  background: #e6f2f6;
  color: #00698f;
  font-weight: 700;
  opacity: 0;
}

.day-cell:hover .cell-add-plus, .cell-add-plus:focus-visible { opacity: 1; }

.cell-events-list { display: grid; gap: 3px; }

/* The event's colour is a stripe, so the text stays readable whatever colour was picked */
.event-pill, .week-event-card {
  width: 100%;
  border: 0;
  border-inline-start: 4px solid var(--ev-color);
  border-radius: 6px;
  background: #eef3f6;
  color: #1f2937;
  text-align: start;
  cursor: pointer;
}

.event-pill {
  display: block;
  min-height: 24px;
  padding: 2px 6px;
  font-size: 0.78rem;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.event-pill:hover, .week-event-card:hover { background: #dcebf1; }
.featured-star { color: #b45309; margin-inline-end: 3px; }

.more-pill {
  min-height: 24px;
  padding: 0 6px;
  border: 0;
  border-radius: 6px;
  background: none;
  color: #00698f;
  font-size: 0.78rem;
  font-weight: 700;
  text-align: start;
}

.more-pill:hover { text-decoration: underline; }

/* Week View */
.week-day-column { min-height: 380px; padding: 0 6px 8px; border-inline-end: 1px solid #eef2f6; }
.week-header-cell { margin: 0 -6px 8px; padding: 8px 0; background: #f8fafc; border-bottom: 1px solid #e2e8f0; text-align: center; }
.week-day-name { font-size: 0.8rem; color: #475569; }
.week-day-num { font-size: 1.125rem; font-weight: 700; color: #1f2937; }
.week-day-num.today-text { color: #00698f; text-decoration: underline; text-underline-offset: 4px; }
.week-event-card { display: block; margin-bottom: 6px; padding: 6px; font-size: 0.8rem; }
.event-card-title { display: block; font-weight: 700; overflow-wrap: anywhere; }
.event-card-time { display: block; color: #475569; }

/* Month on a phone */
.phone-weekdays { margin-bottom: 4px; text-align: center; color: #475569; font-size: 0.72rem; font-weight: 600; }
.phone-day { display: flex; flex-direction: column; align-items: center; min-height: 50px; padding: 3px 0; border: 0; border-radius: 12px; background: none; color: #1f2937; }
.phone-num { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; font-weight: 600; }
.phone-day.other-month .phone-num { color: #64748b; font-weight: 400; }
.phone-day.is-today .phone-num { box-shadow: inset 0 0 0 2px #00698f; }
.phone-day[aria-pressed="true"] .phone-num { background: #00698f; color: #ffffff; }
.phone-dots { display: flex; gap: 3px; height: 7px; margin-top: 3px; }
.phone-dots i { width: 7px; height: 7px; border-radius: 50%; }
.phone-list { margin-top: 12px; padding-top: 14px; border-top: 1px solid #e2e8f0; }
.phone-list h3 { margin: 0 0 10px; color: #00698f; font-size: 1.05rem; font-weight: 700; text-align: start; }

.day-view-container { min-height: 200px; }
.empty-state { padding: 1.5rem 0; text-align: center; color: #475569; }
.load-error { padding: 10px 14px; border-radius: 12px; background: #fef2f2; color: #991b1b; }
.load-error button { min-height: 44px; border: 0; background: none; color: inherit; font-weight: 700; text-decoration: underline; }

/* Windows */
.cal-dialog {
  width: calc(100% - 24px);
  max-width: 500px;
  max-height: calc(100dvh - 24px);
  margin: auto;
  padding: 0;
  border: 0;
  border-radius: 1.25rem;
  background: #ffffff;
  color: #1f2937;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
  text-align: start;
}

.cal-dialog-lg { max-width: 600px; }
.cal-dialog::backdrop { background: rgba(15, 23, 42, 0.5); }

.modal-card { padding: 1.5rem; position: relative; }

.modal-close-btn {
  position: absolute;
  top: 0.5rem;
  inset-inline-end: 0.5rem;
  width: 44px;
  height: 44px;
  border: none;
  border-radius: 12px;
  background: transparent;
  font-size: 1.1rem;
  color: #475569;
}

.modal-header-row {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 1rem;
  padding-inline-end: 36px;
}

.modal-color-strip {
  width: 16px;
  height: 32px;
  border-radius: 8px;
}

.modal-event-title {
  font-size: 1.25rem;
  font-weight: 700;
  margin: 0;
}

.featured-text {
  font-size: 0.75rem;
  color: #d97706;
  font-weight: 600;
}

.modal-body-content {
  margin-bottom: 1.5rem;
}

.info-row { display: flex; gap: 0.75rem; margin-bottom: 0.625rem; font-size: 0.95rem; }
.info-label { flex: 0 0 76px; min-width: 0; font-weight: 600; color: #475569; }
.info-val { flex: 1; min-width: 0; margin: 0; color: #1f2937; overflow-wrap: anywhere; }
.info-desc-box { padding-top: 0.75rem; border-top: 1px solid #e2e8f0; color: #334155; white-space: pre-line; overflow-wrap: anywhere; }

.modal-footer-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.5rem;
}

.btn-delete {
  padding: 0.5rem 1rem;
  border-radius: 0.75rem;
  background: #fef2f2;
  color: #dc2626;
  font-weight: 600;
  font-size: 0.875rem;
  border: none;
  cursor: pointer;
}

.btn-edit {
  padding: 0.5rem 1rem;
  border-radius: 0.75rem;
  background: #f3f4f6;
  color: #374151;
  font-weight: 600;
  font-size: 0.875rem;
  border: none;
  cursor: pointer;
}

.form-title {
  font-size: 1.25rem;
  font-weight: 700;
  margin-bottom: 1rem;
}

.calendar-form {
  display: flex;
  flex-direction: column;
  gap: 0.875rem;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.form-label {
  font-size: 0.75rem;
  font-weight: 600;
  color: #374151;
}

.form-control {
  width: 100%;
  padding: 0.5rem 0.75rem;
  border-radius: 0.75rem;
  border: 1px solid #d1d5db;
  font-size: 0.875rem;
  box-sizing: border-box;
}

.form-grid-2 {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 0.75rem;
}

.color-picker-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.color-swatch {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 2px solid transparent;
  cursor: pointer;
  transition: transform 0.15s ease;
}

.color-swatch.active {
  transform: scale(1.15);
  border-color: #111827;
}

.color-native-input {
  width: 32px;
  height: 32px;
  border-radius: 6px;
  border: 1px solid #d1d5db;
  cursor: pointer;
}

.form-checkbox-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding-top: 0.25rem;
}

.form-checkbox {
  width: 16px;
  height: 16px;
}

.checkbox-label {
  font-size: 0.8125rem;
  font-weight: 600;
  color: #374151;
}

.btn-submit {
  padding: 0.5rem 1.25rem;
  border-radius: 0.75rem;
  background: #00698f;
  color: #ffffff;
  font-weight: 600;
  font-size: 0.875rem;
  border: none;
  cursor: pointer;
}

/* Hero Badges */
.modal-badges-row {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 0.15rem;
}

.hero-text {
  font-size: 0.75rem;
  color: #3730a3;
  font-weight: 700;
}

.hero-checkbox-row {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  padding: 0.5rem 0.75rem;
  border-radius: 0.75rem;
}

.hero-checkbox-label {
  color: #1e293b;
}

/* Searchable Organizer Combobox */
.combobox-group {
  position: relative;
}

.combobox-wrapper {
  position: relative;
  width: 100%;
}

.combobox-trigger {
  display: flex;
  align-items: center;
  justify-content: space-between;
  text-align: start;
  background: #ffffff;
  cursor: pointer;
  min-height: 38px;
}

.combobox-trigger.is-placeholder {
  color: #9ca3af;
}

.combobox-selected-text {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.combobox-chevron {
  font-size: 0.75rem;
  color: #6b7280;
  margin-inline-start: 0.5rem;
}

.combobox-hidden-required {
  position: absolute;
  opacity: 0;
  width: 1px;
  height: 1px;
  pointer-events: none;
  bottom: 0;
  inset-inline-start: 50%;
}

.combobox-dropdown {
  position: absolute;
  top: calc(100% + 4px);
  inset-inline: 0;
  z-index: 1050;
  background: #ffffff;
  border: 1px solid #d1d5db;
  border-radius: 0.75rem;
  box-shadow: 0 12px 28px rgba(0, 0, 0, 0.15);
  overflow: hidden;
}

.combobox-search-box {
  padding: 0.5rem;
  border-bottom: 1px solid #f3f4f6;
  background: #f9fafb;
}

.combobox-search-input {
  width: 100%;
  padding: 0.4rem 0.65rem;
  border: 1px solid #d1d5db;
  border-radius: 0.5rem;
  font-size: 0.8125rem;
  outline: none;
  box-sizing: border-box;
}

.combobox-search-input:focus {
  border-color: #00698f;
  box-shadow: 0 0 0 2px rgba(0, 105, 143, 0.15);
}

.combobox-options-list {
  max-height: 220px;
  overflow-y: auto;
  padding: 0.25rem 0;
}

.combobox-optgroup-label {
  padding: 0.35rem 0.75rem;
  font-size: 0.7rem;
  font-weight: 700;
  text-transform: uppercase;
  color: #00698f;
  background: #f0f9ff;
}

.combobox-option {
  width: 100%;
  border: none;
  background: transparent;
  padding: 0.45rem 0.75rem;
  text-align: start;
  display: flex;
  flex-direction: column;
  gap: 0.1rem;
  cursor: pointer;
  font-size: 0.8125rem;
  color: #1f2937;
  transition: background 0.15s ease;
}

.combobox-option:hover,
.combobox-option.active {
  background: #e0f2fe;
  color: #0369a1;
}

.opt-primary {
  font-weight: 600;
}

.opt-secondary {
  font-size: 0.7rem;
  color: #6b7280;
}

.combobox-empty {
  padding: 0.75rem;
  text-align: center;
  font-size: 0.8125rem;
  color: #9ca3af;
}

.cal-dialog :is(.btn-submit, .btn-edit, .btn-delete) {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  font-size: 0.92rem;
  text-decoration: none;
}

.calendar-app-wrapper :is(button, a, input, select, textarea):focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
.period-title:focus { outline: none; }

@media (max-width: 767px) {
  .calendar-card { padding: 0.75rem; min-height: 0; }
  .calendar-header { gap: 0.5rem; margin-bottom: 0.75rem; padding-bottom: 0.75rem; }
  .period-title { font-size: 1.2rem; }
  .btn-nav { width: 44px; height: 44px; }
  .btn-today, .btn-add-event, .view-btn { min-height: 44px; }
  .header-actions { flex-wrap: wrap; width: 100%; }
  .form-grid-2 { grid-template-columns: minmax(0, 1fr); }
  .cal-dialog .form-control { min-height: 44px; font-size: 1rem; }
  .modal-card { padding: 1.1rem; }
}
</style>
