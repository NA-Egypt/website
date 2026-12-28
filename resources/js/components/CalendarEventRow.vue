<template>
  <button type="button" class="ev-row" :class="`is-${kind}`" :style="{ '--ev-color': event.color || '#00698f' }" @click="$emit('open', event)">
    <span class="ev-row-title">
      <span v-if="event.is_featured" class="ev-row-star" aria-hidden="true">★</span>
      <bdi>{{ event.title }}</bdi>
    </span>
    <span class="ev-row-when">{{ when }}</span>
    <span class="ev-row-kind">{{ kindName }}</span>
    <span class="ev-row-line"><bdi>{{ place }}</bdi></span>
    <span v-if="event.organizer" class="ev-row-line"><bdi>{{ event.organizer }}</bdi></span>
  </button>
</template>

<script>
import { eventKind, kindText } from '../eventText';

export default {
  name: 'CalendarEventRow',
  props: {
    event: { type: Object, required: true },
    when: { type: String, required: true },
    place: { type: String, required: true },
    locale: { type: String, default: 'ar' }
  },
  emits: ['open'],
  computed: {
    kind() {
      return eventKind(this.event);
    },
    kindName() {
      return kindText(this.kind, this.locale);
    }
  }
};
</script>

<style scoped>
.ev-row.is-activities { --kind: #b93a09; --kind-tint: #fff4ea; }
.ev-row.is-meetings { --kind: #1d4ed8; --kind-tint: #eff6ff; }
.ev-row.is-online { --kind: #047857; --kind-tint: #ecfdf5; }

.ev-row {
  display: block;
  width: 100%;
  min-height: 44px;
  margin-bottom: 8px;
  padding: 10px 14px;
  border: 1px solid #cbd5e1;
  border-inline-start: 5px solid var(--ev-color);
  border-radius: 12px;
  background: var(--kind-tint);
  color: #1f2937;
  text-align: start;
  cursor: pointer;
}

.ev-row:hover { border-color: var(--kind); border-inline-start-color: var(--ev-color); }
.ev-row:focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
.ev-row > span { display: block; overflow-wrap: anywhere; }
.ev-row-title { color: #00587a; font-weight: 700; line-height: 1.5; }
.ev-row-star { color: #b45309; }
.ev-row-kind { color: var(--kind); font-weight: 700; font-size: 0.85rem; }
.ev-row-when { color: var(--kind); font-weight: 700; font-size: 0.92rem; }
.ev-row-line { color: #475569; font-size: 0.9rem; }
</style>
