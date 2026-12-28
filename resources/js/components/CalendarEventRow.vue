<template>
  <button type="button" class="ev-row" :style="{ '--ev-color': event.color || '#00698f' }" @click="$emit('open', event)">
    <span class="ev-row-title">
      <span v-if="event.is_featured" class="ev-row-star" aria-hidden="true">★</span>
      <bdi>{{ event.title }}</bdi>
    </span>
    <span class="ev-row-when">{{ when }}</span>
    <span class="ev-row-line"><bdi>{{ place }}</bdi></span>
    <span v-if="event.organizer" class="ev-row-line"><bdi>{{ event.organizer }}</bdi></span>
  </button>
</template>

<script>
export default {
  name: 'CalendarEventRow',
  props: {
    event: { type: Object, required: true },
    when: { type: String, required: true },
    place: { type: String, required: true }
  },
  emits: ['open']
};
</script>

<style scoped>
.ev-row {
  display: block;
  width: 100%;
  min-height: 44px;
  margin-bottom: 8px;
  padding: 10px 14px;
  border: 1px solid #e2e8f0;
  border-inline-start: 5px solid var(--ev-color);
  border-radius: 12px;
  background: #fff;
  color: #1f2937;
  text-align: start;
  cursor: pointer;
}

.ev-row:hover { background: #f0f9ff; }
.ev-row:focus-visible { outline: 3px solid #f59e0b; outline-offset: 2px; }
.ev-row > span { display: block; overflow-wrap: anywhere; }
.ev-row-title { font-weight: 700; line-height: 1.5; }
.ev-row-star { color: #b45309; }
.ev-row-when { color: #00698f; font-weight: 700; font-size: 0.92rem; }
.ev-row-line { color: #475569; font-size: 0.9rem; }
</style>
