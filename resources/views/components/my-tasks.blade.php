@props(['showEmpty' => false])
{{-- What is waiting for the signed-in person. The rules live in App\Services\MyTasks. --}}
@php $tasks = \App\Services\MyTasks::for(auth()->user()); @endphp
@if ($tasks || $showEmpty)
<section class="my-tasks glass-card mb-4" aria-labelledby="my-tasks-title">
    <h2 id="my-tasks-title"><i class="bi bi-check2-square" aria-hidden="true"></i> {{ __('messages.dashboard_home.my_tasks') }}</h2>
    @forelse ($tasks as $task)
        <a class="my-task" data-area="{{ \App\Support\DashboardArea::ofTask($task['key']) }}" href="{{ $task['url'] }}">
            <span class="my-task-icon"><i class="bi bi-{{ $task['icon'] }}" aria-hidden="true"></i></span>
            <span class="my-task-text">
                <strong>{{ __('messages.dashboard_home.tasks.'.$task['key']) }}</strong>
                @if ($task['since'])
                    <small>{{ __('messages.dashboard_home.waiting_since', ['time' => $task['since']->diffForHumans()]) }}</small>
                @endif
            </span>
            <span class="my-task-count">{{ $task['count'] }}</span>
            <i class="bi bi-chevron-{{ app()->getLocale() === 'ar' ? 'left' : 'right' }}" aria-hidden="true"></i>
        </a>
    @empty
        <p class="my-tasks-empty"><i class="bi bi-emoji-smile" aria-hidden="true"></i> {{ __('messages.dashboard_home.all_done') }}</p>
    @endforelse
</section>
<style>
    .my-tasks { padding: 16px; border-radius: 16px; }
    .my-tasks h2 { margin: 0 4px 12px; font-size: 1.15rem; font-weight: 700; color: var(--text-primary); }
    .my-tasks h2 i { color: #2563eb; }
    .my-task { display: flex; align-items: center; gap: 12px; min-height: 60px; padding: 8px 12px; border-radius: 12px; color: var(--text-primary); text-decoration: none; }
    .my-task + .my-task { margin-top: 6px; }
    .my-task { background: rgba(37, 99, 235, .05); }
    .my-task:hover, .my-task:focus-visible { background: rgba(37, 99, 235, .12); color: var(--text-primary); }
    .my-task-icon { display: grid; place-items: center; flex: 0 0 40px; height: 40px; border-radius: 10px; font-size: 1.2rem; color: #1d4ed8; background: rgba(37, 99, 235, .12); }
    .my-task-text { flex: 1; min-width: 0; }
    .my-task-text small { display: block; color: var(--text-secondary); }
    .my-task-count { min-width: 30px; padding: 3px 9px; border-radius: 99px; font-weight: 700; text-align: center; color: #fff; background: #1d4ed8; }
    .my-tasks-empty { margin: 4px; color: var(--text-secondary); }
</style>
@endif
