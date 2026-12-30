<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    
    <!-- Search Engine Exclusion: Do Not Index or Follow -->
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex">
    <meta name="googlebot" content="noindex, nofollow, noarchive, nosnippet, max-image-preview:none">
    <meta name="bingbot" content="noindex, nofollow">

    <title>تسجيل مكالمة خط المساعدة | NA Egypt</title>
    
    <!-- Favicon -->
    <link rel="icon" href="{{ asset('assets/images/na-logo32.webp') }}" type="image/webp">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @php
        $turnstileSiteKey = trim((string)config('services.turnstile.site_key'));
    @endphp

    @if(!empty($turnstileSiteKey))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif

    <style>
        :root {
            --primary: #1d4ed8;
            --primary-light: #eff6ff;
            --primary-hover: #1e40af;
            --accent: #059669;
            --accent-light: #ecfdf5;
            --bg-color: #f1f5f9;
            --card-bg: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border-color: #cbd5e1;
            --border-hover: #94a3b8;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.06), 0 1px 2px rgba(0,0,0,0.04);
            --shadow-md: 0 4px 14px rgba(0,0,0,0.08);
            --shadow-lg: 0 10px 25px rgba(0,0,0,0.09);
            --radius-md: 14px;
            --radius-lg: 20px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Cairo', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-main);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            padding: 20px 14px;
        }

        .container {
            max-width: 820px;
            margin: 0 auto;
            width: 100%;
        }

        /* SVG Icons */
        .svg-icon {
            display: inline-block;
            vertical-align: -0.15em;
            fill: currentColor;
            flex-shrink: 0;
        }

        .text-primary { color: var(--primary); }
        .text-muted { color: var(--text-muted); }

        /* Header Card */
        .form-header-card {
            background: linear-gradient(135deg, #1e3a8a 0%, #1e40af 50%, #2563eb 100%);
            color: #ffffff;
            border-radius: var(--radius-lg);
            padding: 24px 22px;
            margin-bottom: 20px;
            box-shadow: var(--shadow-lg);
            position: relative;
            overflow: hidden;
        }

        .form-header-card::after {
            content: '';
            position: absolute;
            top: -40px;
            left: -40px;
            width: 140px;
            height: 140px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 50%;
            pointer-events: none;
        }

        .header-top {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .header-icon-wrap {
            width: 48px;
            height: 48px;
            background: rgba(255, 255, 255, 0.16);
            backdrop-filter: blur(8px);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            flex-shrink: 0;
        }

        .form-title {
            font-size: 1.35rem;
            font-weight: 800;
            line-height: 1.3;
        }

        .form-subtitle {
            font-size: 0.88rem;
            color: rgba(255, 255, 255, 0.9);
            margin-top: 4px;
        }

        /* Form Card */
        .form-body-card {
            background: var(--card-bg);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-color);
            padding: 30px 24px;
            box-shadow: var(--shadow-sm);
        }

        /* Field Group */
        .field-group {
            margin-bottom: 24px;
            padding-bottom: 22px;
            border-bottom: 1px solid #f1f5f9;
        }

        .field-group:last-of-type {
            border-bottom: none;
            padding-bottom: 0;
            margin-bottom: 24px;
        }

        .field-label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 1rem;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 12px;
        }

        .field-badge-number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: var(--primary-light);
            color: var(--primary);
            font-size: 0.82rem;
            font-weight: 800;
            flex-shrink: 0;
        }

        .required-star {
            color: #ef4444;
            font-weight: bold;
        }

        .optional-badge {
            display: inline-flex;
            align-items: center;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--text-muted);
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 6px;
            margin-right: 6px;
        }

        .field-description {
            font-size: 0.86rem;
            color: var(--text-muted);
            margin-top: -6px;
            margin-bottom: 12px;
        }

        /* Form Controls - 16px font to prevent iOS Safari auto-zoom */
        .form-control {
            width: 100%;
            min-height: 50px;
            padding: 12px 16px;
            border: 1.5px solid var(--border-color);
            border-radius: var(--radius-md);
            background: #ffffff;
            color: var(--text-main);
            font-size: 16px;
            transition: all 0.2s ease;
            touch-action: manipulation;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 120px;
            line-height: 1.5;
        }

        /* Mobile-Friendly Options Grid */
        .options-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
            gap: 10px;
        }

        .options-grid.options-inline {
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        }

        /* Option Card with Minimum 52px Touch Target */
        .option-card {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 52px;
            padding: 14px 16px;
            background: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: var(--radius-md);
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            user-select: none;
            touch-action: manipulation;
        }

        .option-card:hover {
            border-color: var(--border-hover);
            background: #f8fafc;
        }

        .option-card:active {
            transform: scale(0.985);
        }

        .option-card input[type="radio"] {
            appearance: none;
            -webkit-appearance: none;
            width: 22px;
            height: 22px;
            border: 2px solid #94a3b8;
            border-radius: 50%;
            outline: none;
            cursor: pointer;
            position: relative;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .option-card input[type="radio"]:checked {
            border-color: var(--primary);
            background-color: var(--primary);
        }

        .option-card input[type="radio"]:checked::after {
            content: '';
            position: absolute;
            top: 5px;
            left: 5px;
            width: 8px;
            height: 8px;
            background: #ffffff;
            border-radius: 50%;
        }

        .option-card:has(input[type="radio"]:checked) {
            border-color: var(--primary);
            background: var(--primary-light);
            color: #1e3a8a;
            font-weight: 700;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.12);
        }

        .option-text {
            font-size: 0.95rem;
            color: inherit;
            word-break: break-word;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .shift-time-text {
            direction: ltr;
            unicode-bidi: isolate;
            display: inline-block;
            font-variant-numeric: tabular-nums;
        }

        /* Date Picker & Quick-Select Cards */
        .date-quick-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 12px;
        }

        .date-option-card {
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 4px;
            padding: 12px 14px;
            min-height: 58px;
        }

        .date-option-card.active-date-card {
            border-color: var(--primary);
            background: var(--primary-light);
            color: #1e3a8a;
            font-weight: 700;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.12);
        }

        .date-card-header {
            display: flex;
            align-items: center;
            gap: 8px;
            width: 100%;
        }

        .date-card-dot {
            width: 18px;
            height: 18px;
            border: 2px solid #94a3b8;
            border-radius: 50%;
            position: relative;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .date-option-card.active-date-card .date-card-dot {
            border-color: var(--primary);
            background-color: var(--primary);
        }

        .date-option-card.active-date-card .date-card-dot::after {
            content: '';
            position: absolute;
            top: 3px;
            left: 3px;
            width: 8px;
            height: 8px;
            background: #ffffff;
            border-radius: 50%;
        }

        .date-card-title {
            font-size: 0.92rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .date-card-sub {
            font-size: 0.78rem;
            color: var(--text-muted);
            direction: ltr;
            unicode-bidi: isolate;
            font-variant-numeric: tabular-nums;
            padding-right: 26px;
        }

        .date-option-card.active-date-card .date-card-sub {
            color: var(--primary);
            font-weight: 600;
        }

        .date-picker-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            max-width: 320px;
            cursor: pointer;
        }

        .date-picker-icon {
            position: absolute;
            right: 14px;
            color: var(--primary);
            pointer-events: none;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .date-picker-input {
            padding-right: 42px !important;
            cursor: pointer;
            font-weight: 700;
            direction: ltr;
            text-align: right;
            font-variant-numeric: tabular-nums;
            caret-color: transparent;
        }

        .date-picker-input::-webkit-calendar-picker-indicator {
            cursor: pointer;
            opacity: 0.85;
            padding: 4px;
        }

        .date-range-hint {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Conditional Other input */
        .other-input-container {
            margin-top: 12px;
            display: none;
            animation: fadeIn 0.25s ease-in-out;
        }

        .other-input-container.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Yes/No Thumb-Friendly Pill Toggle */
        .yes-no-group {
            display: inline-flex;
            width: 100%;
            max-width: 320px;
            background: #e2e8f0;
            padding: 5px;
            border-radius: 14px;
            gap: 6px;
        }

        .yes-no-pill {
            position: relative;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            user-select: none;
            touch-action: manipulation;
        }

        /* Out of sight, but still reachable by keyboard and screen readers. */
        .yes-no-pill input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
        }

        .yes-no-pill.active-no {
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 2px 5px rgba(0,0,0,0.12);
        }

        .yes-no-pill.active-yes {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 3px 8px rgba(37, 99, 235, 0.35);
        }

        /* Error messages */
        .error-message {
            color: #dc2626;
            font-size: 0.85rem;
            margin-top: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
        }

        [hidden] { display: none !important; }

        .option-card:has(input:focus-visible),
        .yes-no-pill:has(input:focus-visible),
        .date-option-card:focus-visible {
            outline: 3px solid rgba(29, 78, 216, 0.55);
            outline-offset: 2px;
        }

        .field-group { scroll-margin-top: 16px; }
        .field-group.has-error .option-card,
        .field-group.has-error .form-control { border-color: #f87171; }

        .remembered-volunteer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 4px 12px;
            padding: 6px 14px;
            background: var(--primary-light);
            border: 2px solid var(--primary);
            border-radius: var(--radius-md);
        }

        .remembered-volunteer button {
            min-height: 44px;
            background: none;
            border: none;
            color: var(--primary);
            font-size: 0.95rem;
            font-weight: 700;
            text-decoration: underline;
            cursor: pointer;
        }

        /* Submit Button - 54px Touch Target */
        .btn-submit {
            width: 100%;
            min-height: 54px;
            padding: 14px 24px;
            background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
            color: #ffffff;
            font-size: 1.1rem;
            font-weight: 800;
            border: none;
            border-radius: var(--radius-md);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.35);
            transition: all 0.2s ease;
            touch-action: manipulation;
        }

        .btn-submit:hover {
            background: linear-gradient(135deg, #1e40af 0%, #1d4ed8 100%);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(37, 99, 235, 0.4);
        }

        .btn-submit:active {
            transform: scale(0.99);
        }

        .btn-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        /* Inline Form Alert Banner */
        .form-alert-banner {
            background: #fef2f2;
            border: 1.5px solid #f87171;
            border-radius: var(--radius-md);
            padding: 14px 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            color: #991b1b;
            animation: fadeIn 0.25s ease-in-out;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.1);
        }

        .alert-icon-wrapper {
            background: #fee2e2;
            color: #dc2626;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .alert-content-wrapper {
            flex-grow: 1;
        }

        .alert-title {
            font-weight: 800;
            font-size: 0.95rem;
            margin-bottom: 3px;
        }

        .alert-message {
            font-size: 0.88rem;
            line-height: 1.5;
            color: #7f1d1d;
            white-space: pre-line;
        }

        .alert-close-btn {
            background: transparent;
            border: none;
            color: #991b1b;
            font-size: 1.4rem;
            cursor: pointer;
            padding: 0 4px;
            line-height: 1;
        }

        /* Turnstile Center Box */
        .turnstile-wrapper, .recaptcha-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
        }

        /* Fullscreen Success Overlay with 5s countdown */
        .success-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            animation: fadeIn 0.3s ease;
            padding: 16px;
        }

        .success-modal {
            background: #ffffff;
            border-radius: 24px;
            padding: 36px 24px;
            max-width: 420px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 45px rgba(0,0,0,0.3);
            position: relative;
            transform: scale(0.95);
            animation: popUp 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }

        @keyframes popUp {
            to { transform: scale(1); }
        }

        .checkmark-circle {
            width: 76px;
            height: 76px;
            border-radius: 50%;
            background: #dcfce7;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 18px auto;
            animation: bounceIn 0.5s ease;
        }

        @keyframes bounceIn {
            0% { transform: scale(0); opacity: 0; }
            60% { transform: scale(1.15); opacity: 1; }
            100% { transform: scale(1); }
        }

        .modal-title {
            font-size: 1.3rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 8px;
        }

        .modal-desc {
            font-size: 0.92rem;
            color: #64748b;
            margin-bottom: 22px;
        }

        .countdown-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            color: #334155;
            padding: 7px 16px;
            border-radius: 20px;
            font-size: 0.88rem;
            font-weight: 700;
            margin-bottom: 16px;
        }

        .countdown-progress-bar {
            width: 100%;
            height: 6px;
            background: #e2e8f0;
            border-radius: 99px;
            overflow: hidden;
            position: relative;
        }

        .countdown-progress-fill {
            height: 100%;
            width: 100%;
            background: #16a34a;
            transition: width 1s linear;
        }

        .btn-new-call-now {
            margin-top: 18px;
            background: #f8fafc;
            border: 1.5px solid #cbd5e1;
            color: #1e293b;
            font-weight: 700;
            min-height: 46px;
            padding: 10px 22px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 0.92rem;
            width: 100%;
            touch-action: manipulation;
        }

        .btn-new-call-now:active {
            background: #e2e8f0;
        }

        /* Footer */
        .form-footer {
            text-align: center;
            margin-top: 20px;
            font-size: 0.85rem;
            color: #64748b;
        }

        /* Phones: two choices in a row, so the whole form is a short scroll */
        @media (max-width: 640px) {
            body { padding: 8px 8px; }
            .form-header-card { padding: 12px 14px; border-radius: 14px; margin-bottom: 8px; }
            .header-icon-wrap { width: 38px; height: 38px; }
            .form-title { font-size: 1.05rem; }
            .form-subtitle { font-size: 0.78rem; margin-top: 0; }
            .form-body-card { padding: 14px 12px; border-radius: 14px; }
            .field-group, .field-group:last-of-type { margin-bottom: 12px; padding-bottom: 12px; }
            .field-label { margin-bottom: 8px; line-height: 1.4; }
            .options-grid, .options-grid.options-inline { grid-template-columns: 1fr 1fr; gap: 6px; }
            .option-card { min-height: 46px; padding: 6px 10px; gap: 8px; border-width: 1.5px; border-radius: 12px; }
            .option-card input[type="radio"] { width: 18px; height: 18px; }
            .option-card input[type="radio"]:checked::after { top: 4px; left: 4px; width: 6px; height: 6px; }
            .option-text { font-size: 0.88rem; line-height: 1.3; }
            .option-text .svg-icon { display: none; }
            .shift-time-text { font-size: 0.8rem; white-space: nowrap; }
            .date-quick-grid { grid-template-columns: repeat(4, 1fr); gap: 6px; margin-bottom: 8px; }
            .date-option-card { min-height: 50px; padding: 6px 2px; align-items: center; gap: 2px; }
            .date-card-header { justify-content: center; }
            .date-card-dot { display: none; }
            .date-card-title { font-size: 0.85rem; }
            .date-card-sub { font-size: 0.68rem; padding-right: 0; }
            .date-picker-wrapper, .yes-no-group { max-width: 100%; }
            .form-control { min-height: 46px; padding: 8px 14px; }
            textarea.form-control { min-height: 92px; }
            #additional_info { min-height: 64px; }
            .field-description { margin-bottom: 8px; line-height: 1.4; }
            .yes-no-group { padding: 4px; }
            .yes-no-pill { min-height: 44px; padding: 6px 16px; }
            .turnstile-wrapper { margin-bottom: 12px; }
            .btn-submit { font-size: 1.05rem; }
            .form-footer { margin-top: 10px; }
        }

        @media (prefers-reduced-motion: reduce) {
            * { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; }
        }
    </style>
</head>
<body>

<div class="container">
    <!-- Header -->
    <div class="form-header-card">
        <div class="header-top">
            <div class="header-icon-wrap">
                <svg class="svg-icon" width="26" height="26" viewBox="0 0 16 16"><path d="M3.654 1.328a.678.678 0 0 0-1.015-.063L1.605 2.3c-.483.484-.661 1.169-.45 1.77a17.6 17.6 0 0 0 4.168 6.608 17.6 17.6 0 0 0 6.608 4.168c.601.211 1.286.033 1.77-.45l1.034-1.034a.678.678 0 0 0-.063-1.015l-2.307-1.794a.68.68 0 0 0-.58-.122l-2.19.547a1.75 1.75 0 0 1-1.657-.459L5.482 8.062a1.75 1.75 0 0 1-.46-1.657l.548-2.19a.68.68 0 0 0-.122-.58zM15.854.146a.5.5 0 0 1 0 .708L11.707 5H14.5a.5.5 0 0 1 0 1h-4a.5.5 0 0 1-.5-.5v-4a.5.5 0 0 1 1 0v2.793L15.146.146a.5.5 0 0 1 .708 0"/></svg>
            </div>
            <div>
                <h1 class="form-title">تسجيل استجابة مكالمة خط المساعدة</h1>
                <p class="form-subtitle">مجموعة خطوط المساعدة &bull; لجنة العلاقات العامة &bull; زمالة NA مصر</p>
            </div>
        </div>
    </div>

    <!-- Form -->
    <div class="form-body-card">
        <form id="helplineForm" action="{{ route('forms.helpline.submit') }}" method="POST">
            @csrf
            <input type="hidden" name="submission_token" value="{{ \Illuminate\Support\Str::uuid() }}">

            <!-- 1. Duration of Call (First Option) -->
            <div class="field-group" id="group_duration" role="radiogroup" aria-labelledby="label_duration" aria-describedby="error_duration">
                <div class="field-label" id="label_duration">
                    <span class="field-badge-number">1</span>
                    مدة المكالمة
                    <span class="required-star">*</span>
                </div>
                <div class="options-grid options-inline">
                    <label class="option-card">
                        <input type="radio" name="duration" value="less_than_5" required {{ old('duration') === 'less_than_5' ? 'checked' : '' }}>
                        <span class="option-text">أقل من 5 دقائق</span>
                    </label>
                    <label class="option-card">
                        <input type="radio" name="duration" value="more_than_5" required {{ old('duration') === 'more_than_5' ? 'checked' : '' }}>
                        <span class="option-text">أكثر من 5 دقائق</span>
                    </label>
                </div>
                @include('forms.partials.helpline-error', ['field' => 'duration'])
            </div>

            <!-- 2. Call Date (Today by default, restricted to [Today - 3 days .. Today]) -->
            @php
                $computedMinDate = $minDate ?? \Carbon\Carbon::parse($today)->subDays(3)->format('Y-m-d');
                $quickDates = [
                    ['offset' => 0, 'label' => 'اليوم', 'date' => $today],
                    ['offset' => 1, 'label' => 'أمس', 'date' => \Carbon\Carbon::parse($today)->subDays(1)->format('Y-m-d')],
                    ['offset' => 2, 'label' => 'منذ يومين', 'date' => \Carbon\Carbon::parse($today)->subDays(2)->format('Y-m-d')],
                    ['offset' => 3, 'label' => 'منذ 3 أيام', 'date' => $computedMinDate],
                ];
            @endphp
            <div class="field-group" id="group_call_date">
                <label class="field-label" for="call_date">
                    <span class="field-badge-number">2</span>
                    تاريخ المكالمة
                    <span class="required-star">*</span>
                </label>
                <div class="date-quick-grid" id="dateQuickCards" role="group" aria-label="اختيار سريع لتاريخ المكالمة">
                    @foreach($quickDates as $qd)
                    <div class="option-card date-option-card {{ $qd['offset'] === 0 ? 'active-date-card' : '' }}"
                         data-date-offset="{{ $qd['offset'] }}"
                         data-date-value="{{ $qd['date'] }}"
                         role="button"
                         tabindex="0"
                         onclick="selectQuickDateCard(this.getAttribute('data-date-value'))"
                         onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();selectQuickDateCard(this.getAttribute('data-date-value'));}">
                        <div class="date-card-header">
                            <span class="date-card-dot"></span>
                            <span class="date-card-title">{{ $qd['label'] }}</span>
                        </div>
                        <span class="date-card-sub" data-date-display>{{ $qd['date'] }}</span>
                    </div>
                    @endforeach
                </div>
                <div class="date-picker-wrapper" onclick="openCallDatePicker()">
                    <span class="date-picker-icon" aria-hidden="true">
                        <svg class="svg-icon" width="18" height="18" viewBox="0 0 16 16"><path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/></svg>
                    </span>
                    <input type="date"
                           id="call_date"
                           name="call_date"
                           class="form-control date-picker-input"
                           value="{{ old('call_date', $today) }}"
                           min="{{ $computedMinDate }}"
                           max="{{ $today }}"
                           autocomplete="off"
                           required>
                </div>
                <div class="date-range-hint">
                    <svg class="svg-icon" width="14" height="14" viewBox="0 0 16 16"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/><path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0"/></svg>
                    <span>متاح تسجيل المكالمات لتاريخ اليوم أو حتى 3 أيام سابقة كحد أقصى.</span>
                </div>
                @include('forms.partials.helpline-error', ['field' => 'call_date'])
            </div>

            <!-- 3. Call Time / Shifts -->
            <div class="field-group" id="group_shifts" role="radiogroup" aria-labelledby="label_call_time_shift" aria-describedby="error_call_time_shift">
                <div class="field-label" id="label_call_time_shift">
                    <span class="field-badge-number">3</span>
                    توقيت المكالمة (الوردية)
                    <span class="required-star">*</span>
                </div>
                <div class="options-grid">
                    @foreach($shifts as $shift)
                    <label class="option-card">
                        <input type="radio" name="call_time_shift" value="{{ $shift }}" required {{ old('call_time_shift') === $shift ? 'checked' : '' }}>
                        <span class="option-text">
                            <svg class="svg-icon text-primary" width="16" height="16" viewBox="0 0 16 16"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71V3.5z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0z"/></svg>
                            <span dir="ltr" class="shift-time-text">{{ $shift }}</span>
                        </span>
                    </label>
                    @endforeach
                </div>
                @include('forms.partials.helpline-error', ['field' => 'call_time_shift'])
            </div>

            <!-- 4. Types of Callers -->
            <div class="field-group" id="group_caller_type" role="radiogroup" aria-labelledby="label_caller_type" aria-describedby="error_caller_type">
                <div class="field-label" id="label_caller_type">
                    <span class="field-badge-number">4</span>
                    فئة المتصل
                    <span class="required-star">*</span>
                </div>
                <div class="options-grid">
                    @foreach($callerTypes as $type)
                    <label class="option-card">
                        <input type="radio" name="caller_type" value="{{ $type }}" required {{ old('caller_type') === $type ? 'checked' : '' }} onchange="handleCallerTypeChange(this.value)">
                        <span class="option-text">{{ $type }}</span>
                    </label>
                    @endforeach
                </div>
                <div id="caller_type_other_box" class="other-input-container {{ old('caller_type') === 'أخرى' ? 'active' : '' }}">
                    <input type="text" name="caller_type_other" class="form-control" maxlength="255" aria-label="فئة المتصل: أخرى" placeholder="يرجى توضيح فئة المتصل هنا..." value="{{ old('caller_type_other') }}">
                    @include('forms.partials.helpline-error', ['field' => 'caller_type_other'])
                </div>
                @include('forms.partials.helpline-error', ['field' => 'caller_type'])
            </div>

            <!-- 5. How did you know about us? -->
            <div class="field-group" id="group_referral_source" role="radiogroup" aria-labelledby="label_referral_source" aria-describedby="error_referral_source">
                <div class="field-label" id="label_referral_source">
                    <span class="field-badge-number">5</span>
                    كيف عرفت عن الزمالة؟
                    <span class="required-star">*</span>
                </div>
                <div class="options-grid">
                    @foreach($referralSources as $source)
                    <label class="option-card">
                        <input type="radio" name="referral_source" value="{{ $source }}" required {{ old('referral_source') === $source ? 'checked' : '' }} onchange="handleReferralSourceChange(this.value)">
                        <span class="option-text">{{ $source }}</span>
                    </label>
                    @endforeach
                </div>
                <div id="referral_source_other_box" class="other-input-container {{ old('referral_source') === 'أخرى' ? 'active' : '' }}">
                    <input type="text" name="referral_source_other" class="form-control" maxlength="255" aria-label="كيف عرفت عن الزمالة: أخرى" placeholder="يرجى كتابة مصدر المعرفة هنا..." value="{{ old('referral_source_other') }}">
                    @include('forms.partials.helpline-error', ['field' => 'referral_source_other'])
                </div>
                <!-- Hospital Name Box (when لجنة المستشفيات is selected) -->
                <div id="hospital_name_box" class="other-input-container {{ old('referral_source') === 'لجنة المستشفيات' ? 'active' : '' }}">
                    <label class="field-label" style="font-size: 0.95rem; margin-bottom: 6px;" for="hospital_name_input">
                        اسم المستشفى
                        <span class="required-star">*</span>
                    </label>
                    <input type="text" id="hospital_name_input" name="hospital_name" class="form-control" maxlength="255" placeholder="يرجى كتابة اسم المستشفى هنا..." value="{{ old('hospital_name') }}" {{ old('referral_source') === 'لجنة المستشفيات' ? 'required' : '' }}>
                    @include('forms.partials.helpline-error', ['field' => 'hospital_name'])
                </div>
                <!-- Poster Location Box (when ملصقات الزمالة is selected) -->
                <div id="poster_location_box" class="other-input-container {{ old('referral_source') === 'ملصقات الزمالة' ? 'active' : '' }}">
                    <label class="field-label" style="font-size: 0.95rem; margin-bottom: 6px;" for="poster_location_input">
                        مكان الملصق
                        <span class="required-star">*</span>
                    </label>
                    <input type="text" id="poster_location_input" name="poster_location" class="form-control" maxlength="255" placeholder="يرجى كتابة مكان تواجد الملصق (الشارع، المنطقة، المعلم)..." value="{{ old('poster_location') }}" {{ old('referral_source') === 'ملصقات الزمالة' ? 'required' : '' }}>
                    @include('forms.partials.helpline-error', ['field' => 'poster_location'])
                </div>
                @include('forms.partials.helpline-error', ['field' => 'referral_source'])
            </div>

            <!-- 6. Volunteer Names (From DB + Other) -->
            <div class="field-group" id="group_volunteer_name" role="radiogroup" aria-labelledby="label_volunteer_name" aria-describedby="error_volunteer_name">
                <div class="field-label" id="label_volunteer_name">
                    <span class="field-badge-number">6</span>
                    اسم متلقي المكالمة (المتطوع)
                    <span class="required-star">*</span>
                </div>
                <div class="remembered-volunteer" id="rememberedVolunteer" hidden>
                    <span>مسجَّل باسم: <strong id="rememberedVolunteerName"></strong></span>
                    <button type="button" id="changeVolunteer">لست أنت؟ غيّر الاسم</button>
                </div>
                <div class="options-grid" id="volunteerChoices">
                    @foreach($volunteers as $v)
                    <label class="option-card">
                        <input type="radio" name="volunteer_name" value="{{ $v->name }}" required {{ old('volunteer_name') === $v->name ? 'checked' : '' }} onchange="handleOtherToggle('volunteer_name', this.value, 'volunteer_name_other_box')">
                        <span class="option-text">
                            <svg class="svg-icon text-primary" width="16" height="16" viewBox="0 0 16 16"><path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg>
                            {{ $v->name }}
                        </span>
                    </label>
                    @endforeach
                    <label class="option-card">
                        <input type="radio" name="volunteer_name" value="أخرى" required {{ old('volunteer_name') === 'أخرى' ? 'checked' : '' }} onchange="handleOtherToggle('volunteer_name', 'أخرى', 'volunteer_name_other_box')">
                        <span class="option-text">
                            <svg class="svg-icon" style="color: #64748b;" width="15" height="15" viewBox="0 0 16 16"><path d="M15.502 1.94a.5.5 0 0 1 0 .706L14.459 3.69l-2-2L13.502.646a.5.5 0 0 1 .707 0l1.293 1.293zm-1.75 2.456-2-2L4.939 9.21a.5.5 0 0 0-.121.196l-.805 2.414a.25.25 0 0 0 .316.316l2.414-.805a.5.5 0 0 0 .196-.12l6.813-6.814z"/><path fill-rule="evenodd" d="M1 13.5A1.5 1.5 0 0 0 2.5 15h11a1.5 1.5 0 0 0 1.5-1.5v-6a.5.5 0 0 0-1 0v6a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5v-11a.5.5 0 0 1 .5-.5H9a.5.5 0 0 0 0-1H2.5A1.5 1.5 0 0 0 1 2.5z"/></svg>
                            أخرى
                        </span>
                    </label>
                </div>
                <div id="volunteer_name_other_box" class="other-input-container {{ old('volunteer_name') === 'أخرى' ? 'active' : '' }}">
                    <input type="text" name="volunteer_name_other" class="form-control" maxlength="150" aria-label="اسم المتطوع" placeholder="اكتب اسم المتطوع هنا..." value="{{ old('volunteer_name_other') }}">
                    @include('forms.partials.helpline-error', ['field' => 'volunteer_name_other'])
                </div>
                @include('forms.partials.helpline-error', ['field' => 'volunteer_name'])
            </div>

            <!-- 7. Transferred to Step 12 Volunteer (Default: No) -->
            <div class="field-group" id="group_is_step_12" role="radiogroup" aria-labelledby="label_is_step_12" aria-describedby="error_is_step_12">
                <div class="field-label" id="label_is_step_12">
                    <span class="field-badge-number">7</span>
                    هل تم تحويل المكالمة إلى متطوع خطوة 12؟
                    <span class="required-star">*</span>
                </div>
                <div class="yes-no-group">
                    <label class="yes-no-pill active-no" id="pill_step12_no">
                        <input type="radio" name="is_step_12" value="0" {{ old('is_step_12', '0') === '0' ? 'checked' : '' }} onchange="updatePillState('step12', 'no')">
                        لا
                    </label>
                    <label class="yes-no-pill" id="pill_step12_yes">
                        <input type="radio" name="is_step_12" value="1" {{ old('is_step_12') === '1' ? 'checked' : '' }} onchange="updatePillState('step12', 'yes')">
                        نعم
                    </label>
                </div>
                @include('forms.partials.helpline-error', ['field' => 'is_step_12'])
            </div>

            <!-- 8. Brief of Call (Long Textbox) -->
            <div class="field-group" id="group_call_brief">
                <label class="field-label" for="call_brief">
                    <span class="field-badge-number">8</span>
                    نبذة عن المكالمة
                    <span class="required-star" id="brief_required_star" style="{{ in_array(old('caller_type'), ['عضو حالي', 'مكالمة بالخطأ']) ? 'display: none;' : '' }}">*</span>
                    <span class="optional-badge" id="brief_optional_badge" style="{{ in_array(old('caller_type'), ['عضو حالي', 'مكالمة بالخطأ']) ? 'display: inline-flex;' : 'display: none;' }}">(اختياري)</span>
                </label>
                <p class="field-description">سجل ملخصاً واضحاً لما دار في المكالمة وما تم تقديمه للمتصل من معلومات أو مساعدة.</p>
                <textarea id="call_brief" name="call_brief" class="form-control" rows="4" placeholder="اكتب ملخص المكالمة هنا..." {{ in_array(old('caller_type'), ['عضو حالي', 'مكالمة بالخطأ']) ? '' : 'required' }}>{{ old('call_brief') }}</textarea>
                @include('forms.partials.helpline-error', ['field' => 'call_brief'])
            </div>

            <!-- 9. Discuss in Coming Meeting (Default: No) -->
            <div class="field-group" id="group_discuss_in_meeting" role="radiogroup" aria-labelledby="label_discuss_in_meeting" aria-describedby="error_discuss_in_meeting">
                <div class="field-label" id="label_discuss_in_meeting">
                    <span class="field-badge-number">9</span>
                    هل ترغب في مناقشة هذه المكالمة في الاجتماع القادم؟
                    <span class="required-star">*</span>
                </div>
                <div class="yes-no-group">
                    <label class="yes-no-pill active-no" id="pill_meeting_no">
                        <input type="radio" name="discuss_in_meeting" value="0" {{ old('discuss_in_meeting', '0') === '0' ? 'checked' : '' }} onchange="updatePillState('meeting', 'no')">
                        لا
                    </label>
                    <label class="yes-no-pill" id="pill_meeting_yes">
                        <input type="radio" name="discuss_in_meeting" value="1" {{ old('discuss_in_meeting') === '1' ? 'checked' : '' }} onchange="updatePillState('meeting', 'yes')">
                        نعم
                    </label>
                </div>
                @include('forms.partials.helpline-error', ['field' => 'discuss_in_meeting'])
            </div>

            <!-- 10. Additional Information (Optional) -->
            <div class="field-group" id="group_additional_info">
                <label class="field-label" for="additional_info">
                    <span class="field-badge-number">10</span>
                    معلومات إضافية
                    <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">(اختياري)</span>
                </label>
                <textarea id="additional_info" name="additional_info" class="form-control" rows="2" placeholder="أي ملاحظات أو تفاصيل إضافية أخرى إن وجدت...">{{ old('additional_info') }}</textarea>
                @include('forms.partials.helpline-error', ['field' => 'additional_info'])
            </div>

            <!-- Cloudflare Turnstile Spam Prevention Widget -->
            @if(!empty($turnstileSiteKey))
                <div class="turnstile-wrapper">
                    <div class="cf-turnstile" 
                         data-sitekey="{{ $turnstileSiteKey }}" 
                         data-theme="light"
                         data-refresh-expired="auto"
                         data-response-field-name="cf-turnstile-response"
                         data-expired-callback="onTurnstileExpired"
                         data-error-callback="onTurnstileError"></div>
                    @include('forms.partials.helpline-error', ['field' => 'cf-turnstile-response'])
                </div>
            @endif

            <!-- In-Page Alert Banner (Replaces disruptive window.alert popups) -->
            <div id="formAlertBanner" class="form-alert-banner" style="display: none;" role="alert">
                <div class="alert-icon-wrapper">
                    <svg class="svg-icon" width="18" height="18" viewBox="0 0 16 16"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/><path d="M7.002 11a1 1 0 1 1 2 0 1 1 0 0 1-2 0zM7.1 4.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z"/></svg>
                </div>
                <div class="alert-content-wrapper">
                    <div class="alert-title" id="formAlertTitle">تنبيه</div>
                    <div class="alert-message" id="formAlertMessage"></div>
                </div>
                <button type="button" class="alert-close-btn" onclick="hideFormAlert()" aria-label="إغلاق التنبيه">&times;</button>
            </div>

            <!-- Submit Button -->
            <button type="submit" id="submitBtn" class="btn-submit">
                <svg class="svg-icon" width="22" height="22" viewBox="0 0 16 16"><path d="M2.5 8a5.5 5.5 0 0 1 8.25-4.764.5.5 0 0 0 .5-.866A6.5 6.5 0 1 0 14.5 8a.5.5 0 0 0-1 0 5.5 5.5 0 1 1-11 0"/><path d="M15.354 3.354a.5.5 0 0 0-.708-.708L8 9.293 5.354 6.646a.5.5 0 1 0-.708.708l3 3a.5.5 0 0 0 .708 0z"/></svg>
                <span>تسجيل الاستجابة وحفظ المكالمة</span>
            </button>
        </form>
    </div>

    <div class="form-footer">
        &copy; {{ date('Y') }} زمالة المدمنين المجهولين مصر - مجموعة خطوط المساعدة
    </div>
</div>

<!-- 5-Second Success Overlay Modal -->
<div id="successOverlay" class="success-overlay">
    <div class="success-modal">
        <div class="checkmark-circle">
            <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
        </div>
        <h2 class="modal-title">تم تسجيل الاستجابة بنجاح!</h2>
        <p class="modal-desc">شكراً لخدمتك. تم حفظ تفاصيل المكالمة والوقت بدقة.</p>
        
        <div class="countdown-badge">
            <svg class="svg-icon" width="16" height="16" viewBox="0 0 16 16"><path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41zm-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9z"/><path fill-rule="evenodd" d="M8 3c-1.552 0-2.94.707-3.857 1.818a.5.5 0 1 1-.771-.636A6.002 6.002 0 0 1 13.917 7H12.9A5 5 0 0 0 8 3zM3.1 9a5.002 5.002 0 0 0 8.757 2.182.5.5 0 1 1 .771.636A6.002 6.002 0 0 1 2.083 9H3.1z"/></svg>
            <span>العودة للنموذج خلال: <strong id="countdownSec">5</strong> ثوانٍ</span>
        </div>

        <div class="countdown-progress-bar">
            <div id="countdownFill" class="countdown-progress-fill"></div>
        </div>

        <div>
            <button type="button" class="btn-new-call-now" onclick="resetFormImmediately()">
                تسجيل مكالمة جديدة الآن
            </button>
        </div>
    </div>
</div>

<script>
    // Other input toggles
    function handleOtherToggle(radioName, value, targetBoxId) {
        const box = document.getElementById(targetBoxId);
        const input = box ? box.querySelector('input') : null;
        if (!box) return;

        if (value === 'أخرى') {
            box.classList.add('active');
            if (input) {
                input.focus();
                if (window.innerWidth <= 640) {
                    setTimeout(() => {
                        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }, 150);
                }
            }
        } else {
            box.classList.remove('active');
            if (input) input.value = '';
        }
    }

    // Dynamic Caller Type Change
    function handleCallerTypeChange(value) {
        // Toggle 'Other' input
        const otherBox = document.getElementById('caller_type_other_box');
        const otherInput = otherBox ? otherBox.querySelector('input') : null;
        if (value === 'أخرى') {
            if (otherBox) otherBox.classList.add('active');
            if (otherInput) {
                otherInput.focus();
                if (window.innerWidth <= 640) {
                    setTimeout(() => { otherBox.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 150);
                }
            }
        } else {
            if (otherBox) otherBox.classList.remove('active');
            if (otherInput) otherInput.value = '';
        }

        // Toggle call brief optionality for 'عضو حالي' and 'مكالمة بالخطأ'
        const briefTextarea = document.getElementById('call_brief');
        const briefStar = document.getElementById('brief_required_star');
        const briefBadge = document.getElementById('brief_optional_badge');

        if (value === 'عضو حالي' || value === 'مكالمة بالخطأ') {
            if (briefTextarea) briefTextarea.removeAttribute('required');
            if (briefStar) briefStar.style.display = 'none';
            if (briefBadge) briefBadge.style.display = 'inline-flex';
        } else {
            if (briefTextarea) briefTextarea.setAttribute('required', 'required');
            if (briefStar) briefStar.style.display = 'inline';
            if (briefBadge) briefBadge.style.display = 'none';
        }
    }

    // Dynamic Referral Source Change
    function handleReferralSourceChange(value) {
        const otherBox = document.getElementById('referral_source_other_box');
        const otherInput = otherBox ? otherBox.querySelector('input') : null;

        const hospBox = document.getElementById('hospital_name_box');
        const hospInput = document.getElementById('hospital_name_input');

        const posterBox = document.getElementById('poster_location_box');
        const posterInput = document.getElementById('poster_location_input');

        // Other
        if (value === 'أخرى') {
            if (otherBox) otherBox.classList.add('active');
            if (otherInput) {
                otherInput.focus();
                if (window.innerWidth <= 640) {
                    setTimeout(() => { otherBox.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 150);
                }
            }
        } else {
            if (otherBox) otherBox.classList.remove('active');
            if (otherInput) otherInput.value = '';
        }

        // Hospital Name (لجنة المستشفيات)
        if (value === 'لجنة المستشفيات') {
            if (hospBox) hospBox.classList.add('active');
            if (hospInput) {
                hospInput.setAttribute('required', 'required');
                hospInput.focus();
                if (window.innerWidth <= 640) {
                    setTimeout(() => { hospBox.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 150);
                }
            }
        } else {
            if (hospBox) hospBox.classList.remove('active');
            if (hospInput) {
                hospInput.removeAttribute('required');
                hospInput.value = '';
            }
        }

        // Poster Location (ملصقات الزمالة)
        if (value === 'ملصقات الزمالة') {
            if (posterBox) posterBox.classList.add('active');
            if (posterInput) {
                posterInput.setAttribute('required', 'required');
                posterInput.focus();
                if (window.innerWidth <= 640) {
                    setTimeout(() => { posterBox.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 150);
                }
            }
        } else {
            if (posterBox) posterBox.classList.remove('active');
            if (posterInput) {
                posterInput.removeAttribute('required');
                posterInput.value = '';
            }
        }
    }

    // Yes/No pill updates
    function updatePillState(group, value) {
        const yesPill = document.getElementById(`pill_${group}_yes`);
        const noPill = document.getElementById(`pill_${group}_no`);

        if (value === 'yes') {
            yesPill.className = 'yes-no-pill active-yes';
            noPill.className = 'yes-no-pill';
        } else {
            noPill.className = 'yes-no-pill active-no';
            yesPill.className = 'yes-no-pill';
        }
    }

    // In-Page Alert helpers (replaces disruptive window.alert)
    function showFormAlert(message, title = 'تنبيه', focusElement = null) {
        const banner = document.getElementById('formAlertBanner');
        const titleEl = document.getElementById('formAlertTitle');
        const msgEl = document.getElementById('formAlertMessage');
        if (!banner || !msgEl) return;

        titleEl.textContent = title;
        msgEl.textContent = message;
        banner.style.display = 'flex';

        if (focusElement) {
            focusElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
            setTimeout(() => { focusElement.focus(); }, 200);
        } else {
            banner.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function hideFormAlert() {
        const banner = document.getElementById('formAlertBanner');
        if (banner) banner.style.display = 'none';
    }

    /* ----- Errors, each at its question ----- */

    function setError(name, message) {
        const box = document.querySelector(`[data-error-for="${name}"]`);
        if (!box) return false;
        box.querySelector('span').textContent = message;
        box.hidden = !message;
        const group = box.closest('.field-group');
        if (group) group.classList.toggle('has-error', !!group.querySelector('.error-message:not([hidden])'));
        document.querySelectorAll(`#helplineForm [name="${name}"]`).forEach(field => {
            if (message) field.setAttribute('aria-invalid', 'true');
            else field.removeAttribute('aria-invalid');
        });
        return true;
    }

    function clearErrors() {
        document.querySelectorAll('[data-error-for]').forEach(box => setError(box.dataset.errorFor, ''));
    }

    function focusFirstError() {
        const box = document.querySelector('.error-message:not([hidden])');
        if (!box) return;
        const fields = [...document.querySelectorAll(`#helplineForm [name="${box.dataset.errorFor}"]`)];
        const field = fields.find(item => item.checked) || fields[0];
        (box.closest('.field-group') || box).scrollIntoView({ block: 'start' });
        if (field) field.focus({ preventScroll: true });
    }

    const chosen = name => document.querySelector(`#helplineForm input[name="${name}"]:checked`)?.value;
    const typed = name => document.querySelector(`#helplineForm [name="${name}"]`).value.trim();

    /** What still needs an answer: the same rules and words as the server. */
    function missingAnswers() {
        const missing = {};
        const need = (name, answered, message) => { if (!answered) missing[name] = message; };
        const caller = chosen('caller_type');
        const source = chosen('referral_source');

        need('duration', chosen('duration'), 'يرجى اختيار مدة المكالمة.');
        need('call_time_shift', chosen('call_time_shift'), 'يرجى اختيار الوردية / توقيت المكالمة.');
        need('caller_type', caller, 'يرجى اختيار فئة المتصل.');
        if (caller === 'أخرى') need('caller_type_other', typed('caller_type_other'), 'يرجى تحديد فئة المتصل في خانة أخرى.');
        need('referral_source', source, 'يرجى تحديد كيف عرف المتصل عن الزمالة.');
        if (source === 'أخرى') need('referral_source_other', typed('referral_source_other'), 'يرجى توضيح مصدر المعرفة في خانة أخرى.');
        if (source === 'لجنة المستشفيات') need('hospital_name', typed('hospital_name'), 'يرجى كتابة اسم المستشفى.');
        if (source === 'ملصقات الزمالة') need('poster_location', typed('poster_location'), 'يرجى كتابة مكان الملصق.');
        need('volunteer_name', chosen('volunteer_name'), 'يرجى اختيار اسم متلقي المكالمة.');
        if (chosen('volunteer_name') === 'أخرى') need('volunteer_name_other', typed('volunteer_name_other'), 'يرجى كتابة اسم المتطوع في خانة أخرى.');
        if (caller !== 'عضو حالي' && caller !== 'مكالمة بالخطأ') need('call_brief', typed('call_brief'), 'يرجى كتابة نبذة أو ملخص عن المكالمة.');
        return missing;
    }

    /* ----- The volunteer's own name, kept on this device. Nothing about a call is kept. ----- */

    const VOLUNTEER_KEY = 'helpline-volunteer';
    const volunteerBar = document.getElementById('rememberedVolunteer');
    const volunteerChoices = document.getElementById('volunteerChoices');

    function rememberVolunteer() {
        const name = chosen('volunteer_name');
        try {
            if (name && name !== 'أخرى') localStorage.setItem(VOLUNTEER_KEY, name);
        } catch (e) { /* Not allowed on this device: the name is picked each time. */ }
    }

    function showVolunteerChoices() {
        volunteerBar.hidden = true;
        volunteerChoices.hidden = false;
    }

    function applyRememberedVolunteer() {
        showVolunteerChoices();
        if (chosen('volunteer_name')) return; // Sent back by the server with an error
        let name = null;
        try { name = localStorage.getItem(VOLUNTEER_KEY); } catch (e) {}
        // Someone no longer on the list has to pick again.
        const choice = name && [...document.querySelectorAll('input[name="volunteer_name"]')].find(item => item.value === name);
        if (!choice) return;
        choice.checked = true;
        document.getElementById('rememberedVolunteerName').textContent = name;
        volunteerBar.hidden = false;
        volunteerChoices.hidden = true;
    }

    document.getElementById('changeVolunteer').addEventListener('click', () => {
        try { localStorage.removeItem(VOLUNTEER_KEY); } catch (e) {}
        const choices = [...document.querySelectorAll('input[name="volunteer_name"]')];
        choices.forEach(item => { item.checked = false; });
        showVolunteerChoices();
        choices[0].focus();
    });

    /** One token for each call, so two calls that look alike are both saved. */
    function newSubmissionToken() {
        const random = crypto.getRandomValues(new Uint32Array(4));
        document.querySelector('input[name="submission_token"]').value = Array.from(random, part => part.toString(16)).join('-');
    }

    // Turnstile lifecycle callbacks
    function onTurnstileExpired() {
        console.warn('Turnstile token expired. Resetting widget...');
        if (typeof turnstile !== 'undefined') {
            try { turnstile.reset(); } catch (e) {}
        }
    }

    function onTurnstileError() {
        console.warn('Turnstile error occurred. Resetting widget...');
        if (typeof turnstile !== 'undefined') {
            try { turnstile.reset(); } catch (e) {}
        }
    }

    // Background CSRF recovery for expired sessions
    async function refreshCsrfToken() {
        try {
            const resp = await fetch('{{ route("forms.helpline.show") }}', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const text = await resp.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(text, 'text/html');
            const newToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (newToken) {
                document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', newToken);
                const tokenInput = document.querySelector('input[name="_token"]');
                if (tokenInput) tokenInput.value = newToken;
                return newToken;
            }
        } catch (e) {
            console.error('Failed to refresh CSRF token:', e);
        }
        return null;
    }

    // Date bounds & quick-select card helpers (Today .. Today - 3 days)
    function formatLocalDate(dateObj) {
        const year = dateObj.getFullYear();
        const month = String(dateObj.getMonth() + 1).padStart(2, '0');
        const day = String(dateObj.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function getCallDateBounds() {
        const now = new Date();
        const datesByOffset = {};
        for (let offset = 0; offset <= 3; offset++) {
            const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - offset);
            datesByOffset[offset] = formatLocalDate(d);
        }
        return {
            today: datesByOffset[0],
            minDate: datesByOffset[3],
            datesByOffset: datesByOffset
        };
    }

    function syncQuickDateCards(selectedDate) {
        const cards = document.querySelectorAll('#dateQuickCards .date-option-card');
        cards.forEach(card => {
            if (card.getAttribute('data-date-value') === selectedDate) {
                card.classList.add('active-date-card');
                card.setAttribute('aria-pressed', 'true');
            } else {
                card.classList.remove('active-date-card');
                card.setAttribute('aria-pressed', 'false');
            }
        });
    }

    function selectQuickDateCard(dateValue) {
        const dateInput = document.getElementById('call_date');
        if (!dateInput || !dateValue) return;
        const bounds = getCallDateBounds();
        dateInput.min = bounds.minDate;
        dateInput.max = bounds.today;
        dateInput.value = dateValue;
        dateChosen = true;
        syncQuickDateCards(dateValue);
        hideFormAlert();
        setError('call_date', '');
    }

    function openCallDatePicker() {
        const dateInput = document.getElementById('call_date');
        if (!dateInput) return;
        if (typeof dateInput.showPicker === 'function') {
            try {
                dateInput.showPicker();
            } catch (e) {
                dateInput.focus();
            }
        } else {
            dateInput.focus();
        }
    }

    // Today, unless the volunteer has chosen another day that can still be recorded.
    let dateChosen = @json(old('call_date') !== null);

    function initCallDate() {
        const bounds = getCallDateBounds();
        const dateInput = document.getElementById('call_date');
        const chosen = dateChosen && dateInput && dateInput.value >= bounds.minDate && dateInput.value <= bounds.today
            ? dateInput.value
            : bounds.today;

        // Refresh quick-select cards with client's exact local dates
        const cards = document.querySelectorAll('#dateQuickCards .date-option-card');
        cards.forEach(card => {
            const offset = parseInt(card.getAttribute('data-date-offset'), 10);
            if (!isNaN(offset) && bounds.datesByOffset[offset]) {
                const dateStr = bounds.datesByOffset[offset];
                card.setAttribute('data-date-value', dateStr);
                const subEl = card.querySelector('[data-date-display]');
                if (subEl) subEl.textContent = dateStr;
            }
        });

        if (dateInput) {
            dateInput.min = bounds.minDate;
            dateInput.max = bounds.today;
            dateInput.value = chosen;
        }

        syncQuickDateCards(chosen);
    }

    // Initialize pill states and dynamic fields on page load
    document.addEventListener('DOMContentLoaded', () => {
        initCallDate();

        const dateInput = document.getElementById('call_date');
        if (dateInput) {
            // Prevent manual text typing while allowing keyboard navigation and opening picker
            dateInput.addEventListener('keydown', (e) => {
                const allowedKeys = ['Tab', 'Escape', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter', ' '];
                if (!allowedKeys.includes(e.key)) {
                    e.preventDefault();
                }
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openCallDatePicker();
                }
            });

            dateInput.addEventListener('change', () => {
                const bounds = getCallDateBounds();
                dateInput.min = bounds.minDate;
                dateInput.max = bounds.today;
                dateChosen = true;

                if (!dateInput.value) {
                    dateInput.value = bounds.today;
                } else if (dateInput.value > bounds.today) {
                    dateInput.value = bounds.today;
                    showFormAlert('لا يمكن تسجيل مكالمة بتاريخ مستقبلي.', 'تنبيه في التاريخ', dateInput);
                } else if (dateInput.value < bounds.minDate) {
                    dateInput.value = bounds.minDate;
                    showFormAlert('لا يمكن تسجيل مكالمة بتاريخ أقدم من 3 أيام.', 'تنبيه في التاريخ', dateInput);
                } else {
                    hideFormAlert();
                }
                syncQuickDateCards(dateInput.value);
            });
        }

        const step12Val = document.querySelector('input[name="is_step_12"]:checked')?.value;
        if (step12Val === '1') updatePillState('step12', 'yes');
        else updatePillState('step12', 'no');

        const meetingVal = document.querySelector('input[name="discuss_in_meeting"]:checked')?.value;
        if (meetingVal === '1') updatePillState('meeting', 'yes');
        else updatePillState('meeting', 'no');

        const checkedCallerType = document.querySelector('input[name="caller_type"]:checked')?.value;
        if (checkedCallerType) {
            handleCallerTypeChange(checkedCallerType);
        }

        const checkedReferralSource = document.querySelector('input[name="referral_source"]:checked')?.value;
        if (checkedReferralSource) {
            handleReferralSourceChange(checkedReferralSource);
        }

        applyRememberedVolunteer();
        focusFirstError();

        @if(session('success_submitted'))
            triggerSuccessCountdown();
        @endif
    });

    // Returning to an open page, perhaps the next day: refresh the days on offer
    window.addEventListener('pageshow', () => {
        initCallDate();
    });

    // AJAX Submission with 5s countdown
    const form = document.getElementById('helplineForm');
    const overlay = document.getElementById('successOverlay');
    const submitBtn = document.getElementById('submitBtn');
    const countdownSec = document.getElementById('countdownSec');
    const countdownFill = document.getElementById('countdownFill');
    let timerInterval = null;

    form.noValidate = true; // Our messages are at the questions, in Arabic on every device.

    const clearOwnError = event => { if (event.target.name) setError(event.target.name, ''); };
    form.addEventListener('input', clearOwnError);
    form.addEventListener('change', event => {
        clearOwnError(event);
        // Another choice closes the boxes that belonged to the previous one.
        if (event.target.name === 'caller_type') ['caller_type_other', 'call_brief'].forEach(name => setError(name, ''));
        if (event.target.name === 'referral_source') ['referral_source_other', 'hospital_name', 'poster_location'].forEach(name => setError(name, ''));
        if (event.target.name === 'volunteer_name') setError('volunteer_name_other', '');
    });

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        if (submitBtn.disabled) return;
        hideFormAlert();
        clearErrors();

        // Validate call date bounds before checkValidity so custom Arabic alert is shown
        const dateInput = document.getElementById('call_date');
        const bounds = getCallDateBounds();
        if (dateInput) {
            dateInput.min = bounds.minDate;
            dateInput.max = bounds.today;
            if (!dateInput.value) {
                showFormAlert('يرجى تحديد تاريخ المكالمة.', 'تنبيه في التاريخ', dateInput);
                return;
            }
            if (dateInput.value > bounds.today) {
                showFormAlert('لا يمكن تسجيل مكالمة بتاريخ مستقبلي.', 'تنبيه في التاريخ', dateInput);
                return;
            }
            if (dateInput.value < bounds.minDate) {
                showFormAlert('لا يمكن تسجيل مكالمة بتاريخ أقدم من 3 أيام.', 'تنبيه في التاريخ', dateInput);
                return;
            }
        }

        const missing = Object.entries(missingAnswers());
        if (missing.length) {
            missing.forEach(([name, message]) => setError(name, message));
            focusFirstError();
            return;
        }

        // Validate Cloudflare Turnstile if present
        const turnstileWidget = document.querySelector('.cf-turnstile');
        if (turnstileWidget) {
            let turnstileToken = '';
            if (typeof turnstile !== 'undefined') {
                try {
                    turnstileToken = turnstile.getResponse();
                } catch (e) {}
            }
            if (!turnstileToken) {
                turnstileToken = document.querySelector('[name="cf-turnstile-response"]')?.value || '';
            }
            if (!turnstileToken) {
                showFormAlert('يرجى تأكيد التحقق الأمني (Turnstile) قبل الإرسال.', 'التحقق الأمني');
                return;
            }
        }

        submitBtn.disabled = true;
        const btnText = submitBtn.querySelector('span');
        if (btnText) btnText.textContent = 'جارٍ الحفظ...';

        const formData = new FormData(form);

        fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(async response => {
            if (response.status === 419) {
                // CSRF Session mismatch / expired: auto-refresh token
                await refreshCsrfToken();
                if (typeof turnstile !== 'undefined') {
                    try { turnstile.reset(); } catch (e) {}
                }
                throw {
                    status: 419,
                    message: 'انتهت صلاحية الجلسة وتم تجديدها تلقائياً. يرجى النقر مرة أخرى على زر الحفظ للمتابعة.'
                };
            }

            if (!response.ok) {
                const errData = await response.json().catch(() => ({}));
                errData.status = response.status;
                throw errData;
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                rememberVolunteer();
                newSubmissionToken();
                triggerSuccessCountdown();
            } else {
                showFormAlert('حدث خطأ أثناء الحفظ. يرجى مراجعة البيانات والمحاولة مجدداً.', 'خطأ أثناء الحفظ');
            }
        })
        .catch(err => {
            console.error('Submission error:', err);
            // Always auto-reset Turnstile on failure so volunteer can immediately retry without reloading
            if (typeof turnstile !== 'undefined') {
                try { turnstile.reset(); } catch (e) {}
            }

            if (err.errors) {
                const other = Object.entries(err.errors).filter(([name, messages]) => !setError(name, messages[0]));
                if (other.length) showFormAlert(other.map(([, messages]) => messages[0]).join('\n'), 'يرجى مراجعة البيانات المدخلة');
                focusFirstError();
            } else if (err instanceof TypeError) {
                showFormAlert('تعذر الاتصال بالخادم. بياناتك ما زالت هنا؛ تأكد من الإنترنت ثم اضغط حفظ مرة أخرى.', 'لا يوجد اتصال');
            } else if (err.message && !(err.status >= 500)) {
                showFormAlert(err.message, err.status === 419 ? 'تجديد الجلسة' : 'تنبيه');
            } else {
                showFormAlert('حدث خطأ أثناء الحفظ. يرجى مراجعة البيانات والمحاولة مجدداً.', 'خطأ أثناء الحفظ');
            }
        })
        .finally(() => {
            submitBtn.disabled = false;
            const btnText = submitBtn.querySelector('span');
            if (btnText) btnText.textContent = 'تسجيل الاستجابة وحفظ المكالمة';
        });
    });

    function triggerSuccessCountdown() {
        overlay.style.display = 'flex';
        let remaining = 5;
        countdownSec.textContent = remaining;
        countdownFill.style.width = '100%';

        if (timerInterval) clearInterval(timerInterval);

        timerInterval = setInterval(() => {
            remaining--;
            if (remaining >= 0) {
                countdownSec.textContent = remaining;
                countdownFill.style.width = (remaining / 5 * 100) + '%';
            }
            if (remaining <= 0) {
                clearInterval(timerInterval);
                resetFormImmediately();
            }
        }, 1000);
    }

    function resetFormImmediately() {
        if (timerInterval) clearInterval(timerInterval);
        overlay.style.display = 'none';

        hideFormAlert();
        clearErrors();
        form.reset();
        dateChosen = false;
        applyRememberedVolunteer();

        if (typeof turnstile !== 'undefined') {
            try { turnstile.reset(); } catch (e) {}
        }

        initCallDate();

        updatePillState('step12', 'no');
        updatePillState('meeting', 'no');

        // Reset call brief optionality state
        const briefTextarea = document.getElementById('call_brief');
        const briefStar = document.getElementById('brief_required_star');
        const briefBadge = document.getElementById('brief_optional_badge');
        if (briefTextarea) briefTextarea.setAttribute('required', 'required');
        if (briefStar) briefStar.style.display = 'inline';
        if (briefBadge) briefBadge.style.display = 'none';

        document.querySelectorAll('.other-input-container').forEach(box => {
            box.classList.remove('active');
            const inp = box.querySelector('input');
            if (inp) {
                inp.value = '';
                inp.removeAttribute('required');
            }
        });

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
</script>

</body>
</html>
