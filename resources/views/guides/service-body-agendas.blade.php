<x-layout>
    @php
        $shot = fn ($file) => asset('images/guides/service-body-agendas/' . $file);
    @endphp

    <div class="container-fluid px-2 px-sm-3 mt-4 mb-5 mx-auto" dir="rtl" style="max-width: 1200px; width: 100%;">

        {{-- Breadcrumb & Backhead --}}
        <x-backhead>{{ __('messages.sb_agendas_guide') }}</x-backhead>

        {{-- Guide Hero Banner --}}
        <div class="glass-card p-4 p-md-5 rounded-4 mb-4 shadow-sm position-relative overflow-hidden" style="border: 1px solid var(--glass-border); background: linear-gradient(135deg, rgba(124,58,237,0.06) 0%, rgba(37,99,235,0.03) 100%);">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
                <div>
                    <div class="d-inline-flex align-items-center gap-2 px-3 py-1.5 rounded-pill mb-3" style="background: rgba(124,58,237,0.1); color: #7c3aed; font-size: 0.85rem; font-weight: 600;">
                        <i class="bi bi-diagram-3"></i> المناطق والمنتديات &bull; الأجندات
                    </div>
                    <h2 class="fw-bold mb-2" style="color: var(--text-primary);">
                        {{ __('messages.sb_agendas_guide') }}
                    </h2>
                    <p class="text-secondary mb-0" style="max-width: 750px; font-size: 1rem; line-height: 1.6;">
                        الدليل الشامل لخدام المناطق والمنتديات (السكرتير، ممثل المنطقة RCM، والميسر) ولجنة خدمة الإقليم لكتابة أجندة اجتماع المنطقة، إرسالها، اعتمادها، وحفظها تلقائياً في أرشيف أجندة لجنة خدمة الإقليم.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    @if(\App\Services\ServiceBodyAgendaAccess::isRsc(auth()->user()) || auth()->user()->can('create sb agenda'))
                    <a href="{{ route('service-body-agendas.create') }}" class="btn btn-primary rounded-pill px-3 py-2 btn-sm d-inline-flex align-items-center gap-1.5 shadow-sm">
                        <i class="bi bi-plus-lg"></i>
                        <span>إنشاء أجندة</span>
                    </a>
                    @endif
                    <a href="#practical-scenarios" class="btn btn-outline-primary rounded-pill px-3 py-2 btn-sm d-inline-flex align-items-center gap-1.5 shadow-sm">
                        <i class="bi bi-lightning-charge"></i>
                        <span>سيناريوهات عملية</span>
                    </a>
                    <a href="#faq-section" class="btn btn-outline-secondary rounded-pill px-3 py-2 btn-sm d-inline-flex align-items-center gap-1.5 shadow-sm">
                        <i class="bi bi-question-circle"></i>
                        <span>الأسئلة الشائعة</span>
                    </a>
                </div>
            </div>

            {{-- Quick Nav Jump Pills --}}
            <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top" style="border-color: var(--glass-border) !important;">
                <span class="text-secondary small d-flex align-items-center me-2">
                    <i class="bi bi-compass ms-1"></i> الانتقال السريع للخطوات:
                </span>
                @foreach ([
                    'roles-section' => 'الأدوار والصلاحيات',
                    'step-1' => '١. الوصول للأجندات',
                    'step-2' => '٢. بيانات الأجندة',
                    'step-3' => '٣. الأقسام والمرفقات',
                    'step-4' => '٤. مسودة أم إرسال',
                    'step-5' => '٥. الاعتماد أو الإرجاع',
                    'step-6' => '٦. موعد النشر (يوم ١٠)',
                    'step-7' => '٧. الأرشيف والـ PDF',
                ] as $anchor => $label)
                    <a href="#{{ $anchor }}" class="badge rounded-pill px-3 py-2 text-decoration-none transition-hover" style="background: rgba(0,0,0,0.04); color: var(--text-primary); border: 1px solid var(--glass-border);">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Interactive Animated Video Showcase Banner --}}
        <div class="sb-video-banner rounded-4 shadow-sm mb-4 overflow-hidden">
            <div class="p-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px; background: rgba(167,139,250,0.25); border: 2px solid #a78bfa; color: #c4b5fd; font-size: 24px;">
                        <i class="bi bi-play-circle-fill"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge rounded-pill px-2.5 py-1 text-dark" style="font-size: 0.75rem; background: #c4b5fd;">دليل فيديو متحرك</span>
                            <span class="text-white-50 small">&bull; إنشاء &bull; إرسال &bull; اعتماد &bull; نشر</span>
                        </div>
                        <h5 class="fw-bold mb-1 text-white">دليل فيديو تفاعلي: دورة أجندة المنطقة أو المنتدى</h5>
                        <p class="small mb-0" style="max-width: 680px; color: #94a3b8;">
                            شاهد محاكاة متحركة توضح كتابة الأجندة وإضافة الأقسام والمرفقات، إرسالها للجنة خدمة الإقليم واعتمادها، ثم موعد ظهورها للجميع يوم ١٠ وحفظها في الأرشيف.
                        </p>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                    <button type="button" class="btn rounded-pill px-4 py-2 d-inline-flex align-items-center gap-2 fw-bold shadow-sm text-dark" style="background: #c4b5fd;" data-bs-toggle="modal" data-bs-target="#sbAgendaVideoModal">
                        <i class="bi bi-play-fill fs-5"></i>
                        <span>{{ __('messages.watch_video_tutorial') }}</span>
                    </button>
                    <a href="{{ asset('tutorials/sb-agenda-guide-animation.html') }}" target="_blank" class="btn btn-outline-light rounded-pill px-3 py-2 btn-sm d-inline-flex align-items-center gap-1.5" title="{{ __('messages.open_in_new_tab') }}">
                        <i class="bi bi-box-arrow-up-right"></i>
                        <span>{{ __('messages.open_in_new_tab') }}</span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Workflow Overview --}}
        <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm mb-4" id="workflow-overview" style="border: 1px solid var(--glass-border);">
            <h4 class="fw-bold mb-4 d-flex align-items-center gap-2" style="color: var(--text-primary);">
                <i class="bi bi-signpost-split-fill text-primary"></i>
                <span>دورة حياة الأجندة باختصار</span>
            </h4>
            <div class="d-flex flex-column flex-lg-row align-items-stretch gap-2 sb-flow">
                @foreach ([
                    ['icon' => 'bi-pencil-square', 'color' => '#64748b', 'title' => 'مسودة', 'who' => 'السكرتير / RCM', 'desc' => 'كتابة الأجندة وحفظها والتعديل عليها بحرية.'],
                    ['icon' => 'bi-send-fill', 'color' => '#f59e0b', 'title' => 'مُقدّم', 'who' => 'السكرتير / RCM', 'desc' => 'إرسال للجنة خدمة الإقليم + بريد تنبيه، وتُقفل الأجندة للتعديل.'],
                    ['icon' => 'bi-patch-check-fill', 'color' => '#10b981', 'title' => 'معتمد', 'who' => 'لجنة خدمة الإقليم (RSC)', 'desc' => 'موافقة ونشر، مع حفظ نسخة PDF تلقائياً في أرشيف الإقليم.'],
                    ['icon' => 'bi-calendar-event-fill', 'color' => '#2563eb', 'title' => 'متاح للجميع', 'who' => 'تلقائياً', 'desc' => 'تظهر لباقي المستخدمين يوم ١٠ (أو فوراً إن كانت استثنائية).'],
                ] as $i => $node)
                    <div class="flex-fill p-3 rounded-4 text-center position-relative" style="background: {{ $node['color'] }}10; border: 1px solid {{ $node['color'] }}40;">
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center mb-2 text-white" style="width: 44px; height: 44px; background: {{ $node['color'] }};">
                            <i class="bi {{ $node['icon'] }} fs-5"></i>
                        </div>
                        <div class="fw-bold text-dark">{{ $node['title'] }}</div>
                        <div class="small fw-semibold mb-1" style="color: {{ $node['color'] }};">{{ $node['who'] }}</div>
                        <div class="small text-secondary" style="line-height: 1.5;">{{ $node['desc'] }}</div>
                    </div>
                    @if (! $loop->last)
                        <div class="d-flex align-items-center justify-content-center text-secondary fs-4 sb-flow-arrow">
                            <i class="bi bi-arrow-left d-none d-lg-inline"></i>
                            <i class="bi bi-arrow-down d-lg-none"></i>
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="alert border-0 rounded-4 d-flex align-items-start gap-3 mt-4 mb-0" style="background: rgba(239, 68, 68, 0.06);">
                <i class="bi bi-arrow-counterclockwise text-danger fs-4 flex-shrink-0 mt-1"></i>
                <div class="small text-secondary" style="line-height: 1.7;">
                    <strong class="d-block text-dark mb-1">مسار الإرجاع:</strong>
                    إذا وجدت لجنة خدمة الإقليم ملاحظات على أجندة "مُقدّمة"، تضغط <strong>إرجاع للمسودة</strong> فتعود الأجندة لحالة "مسودة" ليعدّلها السكرتير أو الـ RCM ثم يعيد إرسالها.
                </div>
            </div>
        </div>

        {{-- Roles & Permissions --}}
        <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm mb-4" id="roles-section" style="border: 1px solid var(--glass-border);">
            <h4 class="fw-bold mb-4 d-flex align-items-center gap-2" style="color: var(--text-primary);">
                <i class="bi bi-person-badge-fill text-primary"></i>
                <span>الأدوار والصلاحيات</span>
            </h4>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr class="small text-secondary">
                            <th>الخادم</th>
                            <th class="text-center">إنشاء</th>
                            <th class="text-center">تعديل المسودة</th>
                            <th class="text-center">إرسال</th>
                            <th class="text-center">اعتماد / إرجاع</th>
                            <th class="text-center">حذف المسودة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $yes = '<i class="bi bi-check-circle-fill text-success"></i>';
                            $no = '<i class="bi bi-dash-circle text-secondary opacity-50"></i>';
                        @endphp
                        @foreach ([
                            ['name' => 'السكرتير (SEC)', 'p' => [1, 1, 1, 0, 0]],
                            ['name' => 'ممثل المنطقة (RCM)', 'p' => [1, 1, 1, 0, 0]],
                            ['name' => 'الميسر (FAC)', 'p' => [0, 0, 0, 0, 1]],
                            ['name' => 'لجنة خدمة الإقليم (RSC)', 'p' => [1, 1, 1, 1, 1]],
                        ] as $row)
                            <tr>
                                <td class="fw-semibold text-dark">{{ $row['name'] }}</td>
                                @foreach ($row['p'] as $allowed)
                                    <td class="text-center">{!! $allowed ? $yes : $no !!}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small text-secondary mt-3 mb-0">
                <i class="bi bi-info-circle ms-1"></i>
                كل خادم يرى ويتعامل فقط مع أجندات المنطقة أو المنتدى التابع له. لجنة خدمة الإقليم ترى أجندات كل المناطق والمنتديات ويمكنها التصفية حسب الهيئة.
            </p>
        </div>

        {{-- Main Steps Workflow --}}
        <div class="d-flex flex-column gap-5 mt-4">

            {{-- Step 1 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-1" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 1, 'color' => '#2563eb', 'title' => 'الوصول لصفحة أجندات المنطقة', 'subtitle' => 'من القائمة الجانبية: التقارير والأجندات'])

                <p class="text-secondary" style="line-height: 1.8;">
                    من القائمة الجانبية افتح قسم <strong>التقارير والأجندات</strong>، ستجد رابطاً باسم منطقتك أو منتداك (مثلاً: <strong>أجندات منطقة القاهرة</strong>) بالإضافة إلى <strong>أرشيف أجندات المناطق والمنتديات</strong>. صفحة الأجندات تعرض كل أجندات هيئتك بكل حالاتها: مسودة (<code>draft</code>)، مُقدّم (<code>submitted</code>)، معتمد (<code>approved</code>) مع زر <strong>إنشاء أجندة</strong> في الأعلى.
                </p>

                @include('guides.partials.sb-agenda-shot', ['src' => $shot('01-agendas-index.jpg'), 'title' => 'صفحة أجندات المنطقة وزر إنشاء أجندة', 'caption' => 'قائمة أجندات المنطقة بحالاتها المختلفة، وزر "إنشاء أجندة" (انقر على الصورة للتكبير)'])
            </div>

            {{-- Step 2 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-2" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 2, 'color' => '#0ea5e9', 'title' => 'البيانات الأساسية للأجندة', 'subtitle' => 'تاريخ الاجتماع، الاجتماع الاستثنائي، والمجموعات المنضمة'])

                <ul class="text-secondary" style="line-height: 1.9;">
                    <li><strong>تاريخ الاجتماع:</strong> تاريخ انعقاد اجتماع المنطقة أو المنتدى. هذا التاريخ هو الذي يحدد موعد نشر الأجندة (يوم ١٠) ومكان حفظها في أرشيف الإقليم.</li>
                    <li><strong>اجتماع استثنائي:</strong> فعّله فقط لاجتماع طارئ خارج الجدول المعتاد؛ الأجندة الاستثنائية تظهر للجميع فور اعتمادها دون انتظار يوم ١٠، ويُضاف <code>_EX</code> لاسم ملف الـ PDF.</li>
                    <li><strong>مجموعات المنطقة:</strong> تُعرض المجموعات المسجلة في منطقتك تلقائياً.</li>
                    <li><strong>المجموعات المنضمة حديثاً:</strong> اضغط <strong>+ إضافة مجموعة</strong> لكتابة اسم أي مجموعة جديدة انضمت للمنطقة ولم تُسجل بعد على البوابة.</li>
                </ul>

                @include('guides.partials.sb-agenda-shot', ['src' => $shot('02-create-form.jpg'), 'title' => 'نموذج إنشاء أجندة: التاريخ والمجموعات', 'caption' => 'حقل تاريخ الاجتماع، خيار الاجتماع الاستثنائي، وقائمة المجموعات المنضمة'])

                <div class="alert alert-info border-0 rounded-4 d-flex align-items-start gap-3 mt-4 mb-0" style="background: rgba(14, 165, 233, 0.08);">
                    <i class="bi bi-shield-lock-fill text-info fs-4 flex-shrink-0 mt-1"></i>
                    <div>
                        <strong class="d-block text-dark mb-1">لخدام لجنة خدمة الإقليم:</strong>
                        <span class="text-secondary small">عند الإنشاء بحساب RSC يظهر حقل إضافي لاختيار المنطقة أو المنتدى، وتُحمّل مجموعاتها تلقائياً بعد الاختيار.</span>
                    </div>
                </div>
            </div>

            {{-- Step 3 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-3" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 3, 'color' => '#8b5cf6', 'title' => 'أقسام الأجندة والمرفقات', 'subtitle' => 'محرر نصوص بجداول، وحتى ٥ مرفقات'])

                <p class="text-secondary" style="line-height: 1.8;">
                    جسم الأجندة مقسم إلى <strong>أقسام</strong>؛ لكل قسم عنوان اختياري (مثل: تقارير المجموعات، تقرير اللجان، الأعمال القديمة، الأعمال الجديدة) ومحتوى يُكتب في محرر نصوص يدعم التنسيق و<strong>الجداول</strong> (إضافة صف أو عمود، حذف صف أو عمود أو الجدول كاملاً). اضغط <strong>+ إضافة قسم</strong> لإضافة أقسام جديدة، ويجب أن تحتوي الأجندة على قسم واحد على الأقل به محتوى.
                </p>

                @include('guides.partials.sb-agenda-shot', ['src' => $shot('03-sections-attachments.jpg'), 'title' => 'أقسام الأجندة ومحرر الجداول والمرفقات', 'caption' => 'قسم بعنوان ومحتوى منسق مع أدوات الجدول، وقائمة المرفقات أسفل النموذج'])

                <div class="row g-3 mt-2">
                    <div class="col-md-6">
                        <div class="p-3 rounded-4 h-100" style="background: rgba(139,92,246,0.05); border: 1px solid var(--glass-border);">
                            <strong class="d-block text-dark mb-1"><i class="bi bi-paperclip ms-1"></i> المرفقات</strong>
                            <span class="small text-secondary">حتى ٥ ملفات للأجندة الواحدة، بحجم أقصى ٥ ميجابايت لكل ملف. الأنواع المقبولة: PDF، صور PNG/JPG، Word (docx)، Excel (xlsx).</span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 rounded-4 h-100" style="background: rgba(16,185,129,0.05); border: 1px solid var(--glass-border);">
                            <strong class="d-block text-dark mb-1"><i class="bi bi-lightbulb ms-1"></i> نصيحة</strong>
                            <span class="small text-secondary">ضع التقارير المالية والجداول الكبيرة داخل القسم كجدول بدلاً من صورة، ليظهر بشكل واضح في ملف الـ PDF النهائي.</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Step 4 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-4" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 4, 'color' => '#f59e0b', 'title' => 'حفظ كمسودة أم إرسال للجنة خدمة الإقليم؟', 'subtitle' => 'الفرق بين الزرين أسفل النموذج'])

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="p-4 rounded-4 h-100" style="background: rgba(100,116,139,0.06); border: 1px solid var(--glass-border);">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <i class="bi bi-file-earmark fs-4 text-secondary"></i>
                                <h6 class="fw-bold mb-0 text-dark">حفظ كمسودة</h6>
                            </div>
                            <ul class="small text-secondary mb-0" style="line-height: 1.8;">
                                <li>تُحفظ الأجندة ولا يراها أحد خارج هيئتك.</li>
                                <li>يمكنك العودة لها وتعديلها عبر <strong>تعديل المسودة</strong> في أي وقت.</li>
                                <li>يمكن للميسر (FAC) حذفها مع إمكانية التراجع فوراً.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-4 rounded-4 h-100" style="background: rgba(245,158,11,0.07); border: 1px solid rgba(245,158,11,0.3);">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <i class="bi bi-check-circle fs-4 text-warning"></i>
                                <h6 class="fw-bold mb-0 text-dark">إرسال إلى لجنة خدمة الإقليم</h6>
                            </div>
                            <ul class="small text-secondary mb-0" style="line-height: 1.8;">
                                <li>تتحول الحالة إلى <strong>مُقدّم</strong> (<code>submitted</code>).</li>
                                <li>يُرسل بريد تنبيه تلقائي لسكرتارية لجنة خدمة الإقليم.</li>
                                <li>تُقفل الأجندة؛ لا يمكن تعديلها أو حذفها إلا بعد إرجاعها للمسودة.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="alert alert-warning border-0 rounded-4 d-flex align-items-start gap-3 mt-2 mb-0" style="background: rgba(245, 158, 11, 0.08);">
                    <i class="bi bi-exclamation-triangle-fill text-warning fs-4 flex-shrink-0 mt-1"></i>
                    <div class="small text-secondary">
                        <strong class="d-block text-dark mb-1">راجع قبل الإرسال:</strong>
                        بعد الإرسال لن يظهر زر "تعديل المسودة". إذا اكتشفت خطأ، اطلب من ميسر منطقتك الضغط على "إرجاع للمسودة".
                    </div>
                </div>
            </div>

            {{-- Step 5 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-5" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 5, 'color' => '#10b981', 'title' => 'الاعتماد أو الإرجاع (لجنة خدمة الإقليم)', 'subtitle' => 'من صفحة تفاصيل الأجندة المُقدّمة'])

                <p class="text-secondary" style="line-height: 1.8;">
                    تفتح لجنة خدمة الإقليم (RSC) الأجندة ذات الحالة <strong>مُقدّم</strong> (تظهر في النظام بكلمة <code>submitted</code>) فيجد صفحة التفاصيل كاملة: تاريخ الاجتماع وتاريخ الكتابة، المجموعات المسجلة والمنضمة حديثاً، أقسام الأجندة والمرفقات، ثم زرين:
                </p>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge rounded-pill px-3 py-2 bg-success"><i class="bi bi-patch-check ms-1"></i> موافقة ونشر</span>
                    <span class="badge rounded-pill px-3 py-2 bg-warning text-dark"><i class="bi bi-arrow-counterclockwise ms-1"></i> إرجاع للمسودة</span>
                </div>

                @include('guides.partials.sb-agenda-shot', ['src' => $shot('04-agenda-show-approve.jpg'), 'title' => 'صفحة تفاصيل الأجندة وأزرار الاعتماد', 'caption' => 'تفاصيل الأجندة المُقدّمة وأزرار "موافقة ونشر" و"إرجاع للمسودة" وتحميل PDF'])

                <div class="alert alert-success border-0 rounded-4 d-flex align-items-start gap-3 mt-4 mb-0" style="background: rgba(16, 185, 129, 0.08);">
                    <i class="bi bi-archive-fill text-success fs-4 flex-shrink-0 mt-1"></i>
                    <div class="small text-secondary" style="line-height: 1.7;">
                        <strong class="d-block text-dark mb-1">ماذا يحدث عند الضغط على "موافقة ونشر"؟</strong>
                        تتحول الحالة إلى <strong>معتمد</strong>، ويُنشئ النظام ملف PDF ويحفظه تلقائياً في أرشيف أجندة لجنة خدمة الإقليم داخل مجلد اجتماع الإقليم المناسب، دون أي رفع يدوي.
                    </div>
                </div>
            </div>

            {{-- Step 6 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-6" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 6, 'color' => '#2563eb', 'title' => 'موعد ظهور الأجندة للجميع (قاعدة يوم ١٠)', 'subtitle' => 'متى يرى باقي الخدام والمجموعات الأجندة المعتمدة؟'])

                <p class="text-secondary" style="line-height: 1.8;">
                    خدام منطقتك ولجنة خدمة الإقليم يرون الأجندة فوراً. أما باقي المستخدمين فيرون الأجندات <strong>المعتمدة فقط</strong> وبدءاً من <strong>يوم ١٠</strong> وفق القاعدة:
                </p>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="p-3 rounded-4 h-100 text-center" style="background: rgba(37,99,235,0.05); border: 1px solid var(--glass-border);">
                            <div class="small text-secondary mb-1">اجتماع يوم ١ إلى ١٠ من الشهر</div>
                            <div class="fw-bold text-dark">تُنشر يوم ١٠ من نفس الشهر</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-4 h-100 text-center" style="background: rgba(124,58,237,0.05); border: 1px solid var(--glass-border);">
                            <div class="small text-secondary mb-1">اجتماع بعد يوم ١٠</div>
                            <div class="fw-bold text-dark">تُنشر يوم ١٠ من الشهر التالي</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 rounded-4 h-100 text-center" style="background: rgba(239,68,68,0.05); border: 1px solid rgba(239,68,68,0.25);">
                            <div class="small text-secondary mb-1">اجتماع استثنائي</div>
                            <div class="fw-bold text-danger">تُنشر فور الاعتماد</div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle small mb-0">
                        <thead class="text-secondary">
                            <tr><th>تاريخ اجتماع المنطقة</th><th>تاريخ الظهور للجميع</th></tr>
                        </thead>
                        <tbody>
                            <tr><td>٥ مارس</td><td>١٠ مارس</td></tr>
                            <tr><td>١٠ مارس</td><td>١٠ مارس</td></tr>
                            <tr><td>١٨ مارس</td><td>١٠ أبريل</td></tr>
                            <tr><td>٢٢ مارس (استثنائي)</td><td>فور الاعتماد</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Step 7 --}}
            <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm" id="step-7" style="border: 1px solid var(--glass-border);">
                @include('guides.partials.sb-agenda-step-head', ['n' => 7, 'color' => '#06b6d4', 'title' => 'الأرشيف وتحميل الـ PDF', 'subtitle' => 'أين تجد الأجندات القديمة وكيف تُحفظ في أرشيف الإقليم'])

                <p class="text-secondary" style="line-height: 1.8;">
                    صفحة <strong>أرشيف أجندات المناطق والمنتديات</strong> تعرض مجلدات أرشيف لجنة خدمة الإقليم مع البحث والتصفية؛ افتح مجلد <strong>أجندة إجتماع لجنة خدمة الإقليم</strong> ثم السنة والشهر لتصل لملفات أجندات المناطق. ويمكن أيضاً تحميل أي أجندة من صفحة تفاصيلها بزر <strong>تحميل PDF</strong>. يُسمّى الملف بالشكل: <code>اسم_المنطقة_الشهر_السنة.pdf</code> (مثل: <code>منطقة_القاهرة_مارس_2026.pdf</code>).
                </p>

                @include('guides.partials.sb-agenda-shot', ['src' => $shot('05-archive.jpg'), 'title' => 'أرشيف أجندات المناطق والمنتديات', 'caption' => 'مجلدات أرشيف الإقليم مع البحث والتصفية؛ أجندات المناطق داخل مجلد أجندة إجتماع لجنة خدمة الإقليم'])

                <h6 class="fw-bold text-dark mt-4 mb-2"><i class="bi bi-folder2-open ms-1 text-info"></i> في أي اجتماع إقليم تُحفظ أجندتك؟</h6>
                <p class="small text-secondary">تُحفظ نسخة الـ PDF تلقائياً في مجلد "أجندات المناطق و المنتديات" داخل أجندة اجتماع الإقليم القادم حسب تاريخ اجتماع المنطقة:</p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle small mb-0">
                        <thead class="text-secondary"><tr><th>تاريخ اجتماع المنطقة</th><th>أجندة اجتماع الإقليم</th></tr></thead>
                        <tbody>
                            <tr><td>١١ ديسمبر – ١٠ فبراير</td><td>فبراير</td></tr>
                            <tr><td>١١ فبراير – ١٠ أبريل</td><td>أبريل</td></tr>
                            <tr><td>١١ أبريل – ١٠ يونيو</td><td>يونيو</td></tr>
                            <tr><td>١١ يونيو – ١٠ أغسطس</td><td>أغسطس</td></tr>
                            <tr><td>١١ أغسطس – ١٠ أكتوبر</td><td>سبتمبر</td></tr>
                            <tr><td>١١ أكتوبر – ١٠ ديسمبر</td><td>ديسمبر</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Practical Scenarios Section --}}
        <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm mt-5" id="practical-scenarios" style="border: 1px solid var(--glass-border);">
            <h4 class="fw-bold mb-4 border-bottom pb-3 d-flex align-items-center gap-2" style="color: var(--text-primary); border-color: var(--glass-border) !important;">
                <i class="bi bi-lightning-charge-fill text-warning"></i>
                <span>سيناريوهات عملية شائعة</span>
            </h4>

            <div class="row g-4">
                @foreach ([
                    ['A', '#2563eb', 'أجندة الاجتماع الشهري المعتاد', 'السكرتير يكتب الأجندة بعد اجتماع المنطقة مباشرة ويحفظها كمسودة، يراجعها مع الـ RCM ثم يضغط "إرسال إلى لجنة خدمة الإقليم". لجنة خدمة الإقليم تراجعها وتضغط "موافقة ونشر"، فتُحفظ في أرشيف الإقليم وتظهر لباقي الخدام يوم ١٠.'],
                    ['B', '#ef4444', 'اجتماع منطقة طارئ', 'عند عقد اجتماع استثنائي لموضوع عاجل: فعّل خيار "اجتماع استثنائي" عند الإنشاء. بعد اعتماد لجنة خدمة الإقليم تظهر الأجندة فوراً دون انتظار يوم ١٠، ويحمل ملفها اللاحقة _EX.'],
                    ['C', '#f59e0b', 'خطأ بعد الإرسال', 'اكتشفت رقماً خاطئاً في التقرير المالي بعد الإرسال؟ اطلب من لجنة خدمة الإقليم فتح الأجندة والضغط "إرجاع للمسودة"، صحّح الخطأ من "تعديل المسودة" ثم أعد الإرسال.'],
                    ['D', '#10b981', 'مجموعة جديدة انضمت للمنطقة', 'إذا انضمت مجموعة لم تُسجّل بعد على البوابة، أضف اسمها في "المجموعات المنضمة حديثاً" ليعلم الإقليم بها، ووجّه ممثلها للتسجيل مع لجنة تكنولوجيا المعلومات.'],
                ] as [$letter, $color, $title, $body])
                    <div class="col-12 col-md-6">
                        <div class="p-4 rounded-4 h-100" style="background: {{ $color }}08; border: 1px solid var(--glass-border);">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge rounded-pill px-2.5 py-1 text-white" style="background: {{ $color }};">{{ $letter }}</span>
                                <h6 class="fw-bold mb-0 text-dark">{{ $title }}</h6>
                            </div>
                            <p class="text-secondary small mb-0" style="line-height: 1.7;">{{ $body }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- FAQ Section --}}
        <div class="glass-card p-4 p-md-5 rounded-4 shadow-sm mt-5" id="faq-section" style="border: 1px solid var(--glass-border);">
            <h4 class="fw-bold mb-4 border-bottom pb-3 d-flex align-items-center gap-2" style="color: var(--text-primary); border-color: var(--glass-border) !important;">
                <i class="bi bi-question-circle-fill text-primary"></i>
                <span>الأسئلة الشائعة وحل المشكلات</span>
            </h4>

            <div class="accordion accordion-flush" id="sbAgendaFaqAccordion">
                @foreach ([
                    ['لماذا لا يظهر لي زر "إنشاء أجندة"؟', 'الإنشاء متاح للسكرتير وممثل المنطقة (RCM) ولجنة خدمة الإقليم فقط. الاعتماد والإرجاع تقوم بهما لجنة خدمة الإقليم. تأكد أنك مسجل بحساب هيئة الخدمة الصحيح، وإن استمرت المشكلة تواصل مع لجنة تكنولوجيا المعلومات.'],
                    ['لماذا اختفى زر "تعديل المسودة" بعد الإرسال؟', 'الأجندة المُقدّمة مقفلة لحمايتها أثناء المراجعة. يجب أن تقوم لجنة خدمة الإقليم بـ "إرجاع للمسودة" لتتمكن من التعديل مرة أخرى.'],
                    ['اعتمدنا الأجندة ولا يراها باقي الخدام، لماذا؟', 'الأجندات المعتمدة تظهر لباقي المستخدمين بدءاً من يوم ١٠ حسب تاريخ الاجتماع. إن كان الاجتماع طارئاً فيجب تفعيل "اجتماع استثنائي" لتظهر فوراً.'],
                    ['حذفت مسودة بالخطأ، هل يمكن استرجاعها؟', 'نعم، بعد الحذف مباشرة تظهر رسالة نجاح بها زر تراجع لاستعادة المسودة. إن فاتك ذلك تواصل مع لجنة خدمة الإقليم.'],
                    ['هل أحتاج لرفع الأجندة يدوياً لأرشيف الإقليم؟', 'لا. بمجرد الاعتماد يُنشئ النظام ملف PDF ويحفظه تلقائياً في المجلد الصحيح داخل أرشيف أجندة لجنة خدمة الإقليم.'],
                    ['رفع المرفق فشل، ما السبب؟', 'تأكد أن الملف أقل من ٥ ميجابايت ومن الأنواع المسموحة (PDF، PNG، JPG، DOCX، XLSX) وألا يتجاوز عدد المرفقات ٥ ملفات.'],
                ] as $i => [$q, $a])
                    <div class="accordion-item bg-transparent {{ $loop->last ? 'border-0' : 'border-bottom' }}" style="border-color: var(--glass-border) !important;">
                        <h2 class="accordion-header" id="sbFaqHeading{{ $i }}">
                            <button class="accordion-button collapsed bg-transparent fw-bold text-dark px-0" type="button" data-bs-toggle="collapse" data-bs-target="#sbFaq{{ $i }}" aria-expanded="false" aria-controls="sbFaq{{ $i }}">
                                س{{ ['١','٢','٣','٤','٥','٦'][$i] }}: {{ $q }}
                            </button>
                        </h2>
                        <div id="sbFaq{{ $i }}" class="accordion-collapse collapse" aria-labelledby="sbFaqHeading{{ $i }}" data-bs-parent="#sbAgendaFaqAccordion">
                            <div class="accordion-body px-0 text-secondary" style="line-height: 1.7;">{{ $a }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

    </div>

    {{-- Lightbox Zoom Modal for Screenshots --}}
    <div class="modal fade" id="screenshotModal" tabindex="-1" aria-labelledby="screenshotModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content glass-card border-0 shadow-lg" style="background: rgba(255, 255, 255, 0.98); backdrop-filter: blur(25px); border-radius: 20px;">
                <div class="modal-header border-bottom py-3" style="border-color: var(--glass-border) !important;">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="screenshotModalLabel">
                        <i class="bi bi-image text-primary"></i>
                        <span id="modalImageTitle"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body p-2 p-md-3 text-center">
                    <img id="modalImageSrc" src="" alt="صورة توضيحية" class="img-fluid rounded-3 shadow-sm" style="max-height: 80vh; width: auto; object-fit: contain;">
                </div>
            </div>
        </div>
    </div>

    <style>
        .sb-video-banner { background: linear-gradient(135deg, #090d16 0%, #1e293b 100%) !important; color: #f8fafc !important; border: 1px solid rgba(255,255,255,0.08); }
        .sb-video-banner h5 { color: #fff !important; }
    </style>

    <script>
        function openScreenshotModal(src, title) {
            document.getElementById('modalImageSrc').src = src;
            document.getElementById('modalImageTitle').textContent = title;
            const modal = new bootstrap.Modal(document.getElementById('screenshotModal'));
            modal.show();
        }
    </script>
    <x-sb-agenda-video-modal />
</x-layout>
