<template>
  <div class="users-list">
    <!-- The summary: each number opens exactly the people it counts. -->
    <div class="ul-cards" role="group" :aria-label="text.summary">
      <button v-for="card in cards" :key="card.key" type="button" class="ul-card" :aria-pressed="String(card.pressed)" @click="chooseCard(card)">
        <span class="ul-number">{{ counts[card.key] }}</span>
        <span>{{ text[card.key] }}</span>
      </button>
    </div>

    <div class="uf-card ul-filters">
      <input v-model="search" type="search" class="form-control ul-search" :placeholder="text.search" :aria-label="text.search" @input="searchSoon">
      <select v-model="role" class="form-select" :aria-label="text.role" @change="reload">
        <option value="">{{ text.any_role }}</option>
        <option :value="NO_ROLE">{{ text.no_role }}</option>
        <option v-for="item in roles" :key="item.name" :value="item.name">{{ item.label }}</option>
      </select>
      <select v-model="status" class="form-select" :aria-label="text.status" @change="reload">
        <option value="">{{ text.any_status }}</option>
        <option v-for="item in STATUSES" :key="item" :value="item">{{ text[item] }}</option>
      </select>
      <select v-model="serviceBody" class="form-select" :aria-label="text.service_body" @change="reload">
        <option value="">{{ text.any_service_body }}</option>
        <option v-for="item in serviceBodies" :key="item.id" :value="String(item.id)">{{ item.label }}</option>
      </select>
      <button v-if="filtered" type="button" class="btn btn-outline-secondary" @click="clearFilters">{{ text.clear }}</button>
      <a :href="createUrl" class="btn btn-primary ul-add"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ text.add }}</a>
    </div>

    <div v-if="error" class="uf-card ul-message" role="alert">
      <p class="fw-semibold">{{ error === 'session' ? text.session_ended : text.load_failed }}</p>
      <button type="button" class="btn btn-primary" @click="retry">{{ error === 'session' ? text.reload : text.retry }}</button>
    </div>

    <div v-else class="uf-card ul-table" :aria-busy="String(loading)">
      <p v-if="!loaded" class="ul-message" role="status">{{ text.loading }}</p>
      <div v-else-if="!rows.length" class="ul-message" role="status">
        <p class="fw-semibold">{{ text.empty }}</p>
        <button v-if="filtered" type="button" class="btn btn-outline-secondary" @click="clearFilters">{{ text.clear }}</button>
      </div>
      <table v-else class="table align-middle mb-0 na-cards" :class="{ 'ul-stale': loading }">
        <thead>
          <tr>
            <th scope="col" :aria-sort="ariaSort('display_name')">
              <button type="button" class="ul-sort" @click="sortBy('display_name')">{{ text.user }} <i class="bi" :class="sortIcon('display_name')" aria-hidden="true"></i></button>
            </th>
            <th scope="col">{{ text.roles }}</th>
            <th scope="col">{{ text.service_body }}</th>
            <th scope="col" :aria-sort="ariaSort('last_login_at')">
              <button type="button" class="ul-sort" @click="sortBy('last_login_at')">{{ text.last_sign_in }} <i class="bi" :class="sortIcon('last_login_at')" aria-hidden="true"></i></button>
            </th>
            <th scope="col">{{ text.actions }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="user in rows" :key="user.id">
            <td class="na-cards-title">
              <span class="ul-person">
                <bdi class="ul-name">{{ user.formatted_name }}</bdi>
                <span v-if="user.id === currentUserId" class="access-badge">{{ text.you }}</span>
                <span class="ul-email" dir="ltr">{{ user.email }}</span>
              </span>
            </td>
            <td :data-label="text.roles">
              <span v-if="!user.role_labels.length" class="ul-warn">{{ text.no_role }}</span>
              <span v-else class="ul-roles"><span v-for="label in user.role_labels" :key="label" class="access-badge">{{ label }}</span></span>
            </td>
            <td :data-label="text.service_body">{{ user.service_body_name || text.none }}</td>
            <td :data-label="text.status">
              <span class="ul-state">
                <span class="access-badge" :class="`ul-${user.status}`">{{ text[user.status] }}</span>
                <span v-if="user.last_login_human" class="uf-role-text" :title="user.last_login_at_formatted">{{ user.last_login_human }}</span>
              </span>
            </td>
            <td class="na-cards-actions">
              <div class="ul-actions">
                <a :href="url('edit', user)" class="btn btn-outline-primary" :aria-label="named(text.edit_named, user)">{{ text.edit }}</a>
                <div class="dropdown">
                  <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config="{&quot;strategy&quot;:&quot;fixed&quot;}" aria-expanded="false" :aria-label="named(text.more_named, user)">{{ text.more }}</button>
                  <ul class="dropdown-menu">
                    <li><button type="button" class="dropdown-item" @click="view(user)">{{ text.view }}</button></li>
                    <template v-if="user.id !== currentUserId">
                      <li v-if="!user.is_super_admin && user.status !== 'deactivated'"><button type="button" class="dropdown-item" @click="signInAs(user)">{{ text.signInAs }}</button></li>
                      <li v-if="user.status === 'deactivated'"><button type="button" class="dropdown-item" @click="reactivate(user)">{{ text.reactivate }}</button></li>
                      <li v-else><button type="button" class="dropdown-item" @click="deactivate(user)">{{ text.deactivate }}</button></li>
                      <li><hr class="dropdown-divider"></li>
                      <li><button type="button" class="dropdown-item text-danger" @click="remove(user)">{{ text.delete }}</button></li>
                    </template>
                  </ul>
                </div>
              </div>
            </td>
          </tr>
        </tbody>
      </table>

      <div v-if="loaded && rows.length" class="ul-pages">
        <span role="status">{{ fill(text.found, { from, to, total }) }}</span>
        <nav v-if="pages > 1" :aria-label="fill(text.page, { page, pages })">
          <button type="button" class="btn btn-outline-secondary" :disabled="page <= 1" @click="goTo(page - 1)">{{ text.previous }}</button>
          <span>{{ fill(text.page, { page, pages }) }}</span>
          <button type="button" class="btn btn-outline-secondary" :disabled="page >= pages" @click="goTo(page + 1)">{{ text.next }}</button>
        </nav>
      </div>
    </div>

    <dialog ref="details" class="ul-details" aria-labelledby="ul-details-name" @click.self="details.close()">
      <template v-if="shown">
        <h3 id="ul-details-name" class="uf-heading"><bdi>{{ shown.formatted_name }}</bdi></h3>
        <dl>
          <dt>{{ text.email }}</dt><dd><bdi>{{ shown.email }}</bdi></dd>
          <dt>{{ text.roles }}</dt><dd>{{ shown.role_labels.join(' + ') || text.no_role }}</dd>
          <dt>{{ text.service_body }}</dt><dd>{{ shown.service_body_name || text.none }}</dd>
          <dt>{{ text.status }}</dt><dd>{{ text[shown.status] }}</dd>
          <dt>{{ text.last_sign_in }}</dt><dd>{{ shown.last_login_at_formatted || text.never }}</dd>
          <dt>{{ text.added }}</dt><dd>{{ shown.created_at_formatted || text.none }}</dd>
        </dl>
        <div class="ul-actions">
          <a :href="url('edit', shown)" class="btn btn-primary">{{ text.edit }}</a>
          <button type="button" class="btn btn-outline-secondary" @click="details.close()">{{ text.close }}</button>
        </div>
      </template>
    </dialog>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import axios from 'axios';
import { confirmAction } from '../confirm.js';
import { notify } from '../notify';
import { useRememberedFilters } from './useRememberedFilters.js';

const props = defineProps({
  fetchUrl: { type: String, required: true },
  createUrl: { type: String, required: true },
  // Addresses with __ID__ in place of the user's id.
  urls: { type: Object, required: true },
  currentUserId: { type: Number, default: null },
  roles: { type: Array, default: () => [] },
  serviceBodies: { type: Array, default: () => [] },
  initialCounts: { type: Object, required: true },
  text: { type: Object, required: true },
});

const NO_ROLE = '-';
const STATUSES = ['active', 'recent', 'never', 'deactivated'];

const rows = ref([]);
const counts = ref(props.initialCounts);
const total = ref(0);
const from = ref(0);
const to = ref(0);
const page = ref(1);
const pages = ref(1);
const loading = ref(false);
const loaded = ref(false);
const error = ref('');

const search = ref('');
const role = ref('');
const status = ref('');
const serviceBody = ref('');
const sortColumn = ref('id');
const sortDirection = ref('desc');

const fill = (sentence, values) => sentence.replace(/:([a-z]+)/g, (match, key) => values[key] ?? match);
const named = (sentence, user) => fill(sentence, { name: user.formatted_name });
const url = (name, user) => props.urls[name].replace('__ID__', user.id);

const filtered = computed(() => Boolean(search.value || role.value || status.value || serviceBody.value));
const onlyFilter = (key, value) => !search.value && !serviceBody.value
  && role.value === (key === 'role' ? value : '') && status.value === (key === 'status' ? value : '');
const cards = computed(() => [
  { key: 'all', pressed: !filtered.value },
  ...['recent', 'never', 'deactivated'].map((key) => ({ key, status: key, pressed: onlyFilter('status', key) })),
  { key: 'no_role', role: NO_ROLE, pressed: onlyFilter('role', NO_ROLE) },
]);

let latest = 0;
let waiting;

async function load() {
  clearTimeout(waiting);
  const request = ++latest;
  loading.value = true;
  error.value = '';
  try {
    const { data } = await axios.get(props.fetchUrl, {
      headers: { Accept: 'application/json' },
      params: {
        page: page.value,
        sort_by: sortColumn.value,
        sort_dir: sortDirection.value,
        search: search.value.trim() || undefined,
        role_name: role.value && role.value !== NO_ROLE ? role.value : undefined,
        no_role: role.value === NO_ROLE ? 1 : undefined,
        status: status.value || undefined,
        service_body_id: serviceBody.value || undefined,
      },
    });
    // A slower, older answer must not replace a newer one.
    if (request !== latest) return;
    if (!Array.isArray(data?.data)) throw new Error('Unexpected answer');
    // The last person on the last page was removed.
    if (!data.data.length && data.last_page < page.value) {
      page.value = data.last_page;
      await load();
      return;
    }
    rows.value = data.data;
    counts.value = data.counts;
    total.value = data.total;
    from.value = data.from;
    to.value = data.to;
    pages.value = data.last_page;
    loaded.value = true;
  } catch (problem) {
    if (request !== latest) return;
    console.error('Users list:', problem);
    error.value = [401, 419].includes(problem.response?.status) ? 'session' : 'failed';
  } finally {
    if (request === latest) loading.value = false;
  }
}

function reload() {
  page.value = 1;
  return load();
}

function searchSoon() {
  clearTimeout(waiting);
  waiting = setTimeout(reload, 350);
}

function retry() {
  if (error.value === 'session') window.location.reload();
  else load();
}

function goTo(number) {
  page.value = number;
  load();
}

function setFilters(values = {}) {
  search.value = '';
  serviceBody.value = '';
  role.value = values.role ?? '';
  status.value = values.status ?? '';
  reload();
}
const clearFilters = () => setFilters();
// A second press on the same card shows everyone again.
const chooseCard = (card) => setFilters(card.pressed ? {} : card);

function sortBy(column) {
  if (sortColumn.value === column) sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
  else {
    sortColumn.value = column;
    sortDirection.value = column === 'last_login_at' ? 'desc' : 'asc';
  }
  reload();
}
const sortIcon = (column) => (sortColumn.value !== column ? 'bi-arrow-down-up' : sortDirection.value === 'asc' ? 'bi-sort-up' : 'bi-sort-down');
const ariaSort = (column) => (sortColumn.value !== column ? undefined : sortDirection.value === 'asc' ? 'ascending' : 'descending');

const details = ref(null);
const shown = ref(null);
async function view(user) {
  shown.value = user;
  await nextTick();
  details.value.showModal();
}

const token = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** Sends the request. Returns the answer, or null after showing what went wrong. */
async function send(method, name, user) {
  try {
    const { data } = await axios({ method, url: url(name, user), headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token() } });
    return data ?? {};
  } catch (problem) {
    notify({ type: 'error', message: problem.response?.data?.message || props.text.actionFailed });
    return null;
  }
}

async function change(method, name, user, message) {
  const answer = await send(method, name, user);
  if (!answer) return;
  notify({ message: answer.message || message });
  await load();
}

async function signInAs(user) {
  const agreed = await confirmAction({
    message: `${user.formatted_name}: ${props.text.confirmSignInAs}`,
    confirmText: props.text.signInAs,
    danger: false,
  });
  if (!agreed) return;
  const form = document.createElement('form');
  form.method = 'POST';
  form.action = url('signInAs', user);
  const field = document.createElement('input');
  field.type = 'hidden';
  field.name = '_token';
  field.value = token();
  form.append(field);
  document.body.append(form);
  form.submit();
}

async function deactivate(user, reason = '') {
  const agreed = await confirmAction({
    message: named(props.text.confirmDeactivate, user),
    details: reason || props.text.confirmDeactivateDetails,
    confirmText: props.text.deactivate,
  });
  if (agreed) await change('post', 'deactivate', user);
}

async function reactivate(user) {
  const agreed = await confirmAction({ message: named(props.text.confirmReactivate, user), confirmText: props.text.reactivate, danger: false });
  if (agreed) await change('post', 'reactivate', user);
}

async function remove(user) {
  // Ask the server first: deleting someone who owns groups or stock records
  // would delete those too, so the answer may be "deactivate instead".
  const check = await send('get', 'deleteCheck', user);
  if (!check) return;
  if (check.problem) {
    if (check.can_deactivate) await deactivate(user, check.problem);
    else notify({ type: 'error', message: check.problem });
    return;
  }
  const agreed = await confirmAction({ message: named(props.text.confirmDelete, user), confirmText: props.text.delete });
  if (agreed) await change('delete', 'delete', user, props.text.deleted);
}

useRememberedFilters('users', {
  search,
  choices: { selectedRole: role, status, serviceBody },
  view: { sortColumn, sortDirection },
  reset: clearFilters,
});
// A remembered choice may be gone by now, and the old list sorted by "name".
if (role.value !== NO_ROLE && !props.roles.some((item) => item.name === role.value)) role.value = '';
if (!STATUSES.includes(status.value)) status.value = '';
if (!props.serviceBodies.some((item) => String(item.id) === serviceBody.value)) serviceBody.value = '';
if (!['id', 'display_name', 'last_login_at'].includes(sortColumn.value)) sortColumn.value = 'display_name';

onMounted(load);
</script>
