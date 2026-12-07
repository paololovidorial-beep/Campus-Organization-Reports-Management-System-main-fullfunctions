<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OrgTrack | Campus Student Organization Narrative Accomplishment and Summary Reports</title>
    <meta name="description" content="OrgTrack is CSU Aparri's platform for student organization GPOA submissions, activity monitoring, communication letters, narrative reports, and OSDW review.">
    <meta property="og:title" content="OrgTrack | CSU Aparri Student Organization Reports">
    <meta property="og:description" content="Plan, submit, and track student organization activities with OrgTrack at Cagayan State University - Aparri.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('images/hero-bg.jpg') }}">
    <link rel="preload" as="image" href="{{ asset('images/hero-bg.jpg') }}" fetchpriority="high">

    {{-- Google Fonts: Sora + Inter --}}
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    {{-- Bootstrap 5 --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">

    {{-- Font Awesome 6 --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

    {{-- Custom CSS --}}
    <link rel="stylesheet" href="{{ asset('css/welcomeblade.css') }}?v={{ filemtime(public_path('css/welcomeblade.css')) }}">
</head>
<body>

    {{-- ========================================================
         NAVBAR  —  header navigation layout update
    ======================================================== --}}
    <nav class="site-navbar" aria-label="Main navigation" x-data="{ mobileMenuOpen: false }">
        <div class="navbar-inner">
            <a href="{{ url('/') }}" class="nav-brand">
                <img src="{{ asset('images/orgTracklogo.png') }}" alt="OrgTrack logo" class="nav-logo-img">
                <span class="nav-brand-text">OrgTrack</span>
            </a>

            <ul class="nav-links">
                <li><a href="#top" class="nav-link is-active">Home</a></li>
                <li><a href="#features" class="nav-link">Features</a></li>
                <li><a href="#about" class="nav-link">About</a></li>
                <li><a href="#how-it-works" class="nav-link">How It Works</a></li>
                <li><a href="#organizations" class="nav-link">Organization Chart</a></li>
            </ul>

            <div class="nav-auth">
                <button type="button"
                        class="hamburger"
                        aria-label="Toggle navigation"
                        :aria-expanded="mobileMenuOpen"
                        @click="mobileMenuOpen = !mobileMenuOpen">
                    <span :class="{ 'is-open': mobileMenuOpen }"></span>
                    <span :class="{ 'is-open': mobileMenuOpen }"></span>
                    <span :class="{ 'is-open': mobileMenuOpen }"></span>
                </button>

                @guest
                    <a href="{{ route('login') }}" class="nav-auth-link" data-login-modal-open>Login</a>
                @else
                    <a href="{{ url('/dashboard') }}" class="nav-auth-link">Dashboard</a>
                @endguest
            </div>
        </div>

        <div class="mobile-nav-panel"
             x-show="mobileMenuOpen"
             x-transition:enter="mobile-nav-enter"
             x-transition:enter-start="mobile-nav-enter-start"
             x-transition:enter-end="mobile-nav-enter-end"
             x-transition:leave="mobile-nav-leave"
             x-transition:leave-start="mobile-nav-leave-start"
             x-transition:leave-end="mobile-nav-leave-end"
             @click.outside="mobileMenuOpen = false"
             x-cloak
             style="display: none;">
            <div class="mobile-nav-header">
                <span>Menu</span>
                <button type="button" class="mobile-nav-close" aria-label="Close menu" @click="mobileMenuOpen = false">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <ul class="mobile-nav-links">
                <li class="mobile-nav-item"><a href="#top" class="mobile-nav-link" @click="mobileMenuOpen = false">Home</a></li>
                <li class="mobile-nav-item"><a href="#features" class="mobile-nav-link" @click="mobileMenuOpen = false">Features</a></li>
                <li class="mobile-nav-item"><a href="#about" class="mobile-nav-link" @click="mobileMenuOpen = false">About</a></li>
                <li class="mobile-nav-item"><a href="#how-it-works" class="mobile-nav-link" @click="mobileMenuOpen = false">How It Works</a></li>
                <li class="mobile-nav-item"><a href="#organizations" class="mobile-nav-link" @click="mobileMenuOpen = false">Organization Chart</a></li>
                <li class="mobile-nav-item mobile-auth-item">
                    @guest
                        <a href="{{ route('login') }}" class="nav-auth-link mobile-auth-link" data-login-modal-open @click="mobileMenuOpen = false">Login</a>
                    @else
                        <a href="{{ url('/dashboard') }}" class="nav-auth-link mobile-auth-link" @click="mobileMenuOpen = false">Dashboard</a>
                    @endguest
                </li>
            </ul>
        </div>
    </nav>

    {{-- ========================================================
         HERO — heading
    ======================================================== --}}
    <section id="top" class="hero hero-with-bg">
        <div class="hero-container">
            <div class="hero-content">
                <h1 class="hero-heading">Manage Student Organizations.<br>Simplify Every Activity.</h1>
                <p class="hero-sub">OrgTrack provides a centralized platform for student organizations to manage their GPOA, monitor planned activities, submit communication letters, and track narrative report submissions.</p>
                <div class="hero-btns">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn-primary-cta">
                            <i class="fas fa-arrow-right-to-bracket" aria-hidden="true"></i> Go to Dashboard
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="btn-primary-cta" data-login-modal-open>
                            <i class="fas fa-arrow-right-to-bracket" aria-hidden="true"></i> Get Started
                        </a>
                    @endauth
                    <a href="#how-it-works" class="btn-outline-cta">
                        <i class="fas fa-compass" aria-hidden="true"></i> How It Works
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- Flash messages --}}
    <x-flash-messages />

    {{-- ========================================================
         BENEFITS SECTION
    ======================================================== --}}
    <section id="features" class="section-block section-benefits">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">Why Use OrgTrack?</h2>
                <p class="section-subtitle">Everything student organizations need to monitor and manage their activities in one centralized platform.</p>
            </div>

            <div class="row g-4">
                <div class="col-md-6 col-lg-4">
                    <div class="benefit-item">
                        <div class="benefit-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-up"></i></div>
                        <h5 class="benefit-title">Easy Submission</h5>
                        <p class="benefit-text">Submit GPOA, activity requests, communication letters, and narrative reports through organized digital workflows.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="benefit-item">
                        <div class="benefit-icon" aria-hidden="true"><i class="fa-solid fa-chart-line"></i></div>
                        <h5 class="benefit-title">Real-Time Monitoring</h5>
                        <p class="benefit-text">Monitor activity implementation, submission status, and report progress.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="benefit-item">
                        <div class="benefit-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved fa-shield-alt"></i></div>
                        <h5 class="benefit-title">Secure Document Management</h5>
                        <p class="benefit-text">Keep important organizational documents protected and accessible through authorized application features.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="benefit-item">
                        <div class="benefit-icon" aria-hidden="true"><i class="fa-solid fa-building-columns"></i></div>
                        <h5 class="benefit-title">Centralized Organization Records</h5>
                        <p class="benefit-text">Keep organizational information, officer records, and activity history organized.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="benefit-item">
                        <div class="benefit-icon" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></div>
                        <h5 class="benefit-title">Transparent Monitoring</h5>
                        <p class="benefit-text">Track document submissions and administrative feedback through clear status information.</p>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="benefit-item">
                        <div class="benefit-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-down"></i></div>
                        <h5 class="benefit-title">Reporting and Analytics</h5>
                        <p class="benefit-text">Provide organized activity summaries and monitoring reports for OSDW.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="about" class="section-block about-orgtrack-section">
        <div class="container">
            <div class="about-orgtrack-layout">
                <div class="about-orgtrack-copy">
                    <p class="about-eyebrow">CSU Aparri · OSDW</p>
                    <h2 class="section-title">About OrgTrack</h2>
                    <p class="about-orgtrack-description">OrgTrack is a centralized monitoring and tracking platform developed to support the Office of Student Development and Welfare in monitoring student organization activities and documentation. It provides a structured environment for managing General Plans of Action, activity requests, communication letters, narrative reports, and organizational monitoring records.</p>
                </div>
                <div class="about-highlights" aria-label="OrgTrack principles">
                    <article class="about-highlight">
                        <span class="about-highlight-icon" aria-hidden="true"><i class="fa-solid fa-eye"></i></span>
                        <div><h3>Purpose</h3><p>Improve the monitoring of student organization activities.</p></div>
                    </article>
                    <article class="about-highlight">
                        <span class="about-highlight-icon" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
                        <div><h3>Transparency</h3><p>Provide accessible submission and monitoring information.</p></div>
                    </article>
                    <article class="about-highlight">
                        <span class="about-highlight-icon" aria-hidden="true"><i class="fa-solid fa-folder-open"></i></span>
                        <div><h3>Organization</h3><p>Centralize important organizational records and reports.</p></div>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section id="how-it-works" class="section-block section-light how-it-works-section">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">How OrgTrack Works</h2>
                <p class="section-subtitle">From GPOA submission to activity monitoring and reporting.</p>
            </div>
            <div class="workflow-steps">
                <article class="workflow-step">
                    <span class="workflow-number">01</span>
                    <h3>Set Document Deadlines</h3>
                    <p>OSDW establishes submission deadlines for GPOA, activity requests, and narrative reports.</p>
                </article>
                <article class="workflow-step">
                    <span class="workflow-number">02</span>
                    <h3>Submit GPOA</h3>
                    <p>Organizations submit their GPOA PDF and encode or import their planned activities.</p>
                </article>
                <article class="workflow-step">
                    <span class="workflow-number">03</span>
                    <h3>Submit Activity Request</h3>
                    <p>Organizations provide activity schedules, venues, objectives, budgets, SDGs, program flow, and signed communication letters.</p>
                </article>
                <article class="workflow-step">
                    <span class="workflow-number">04</span>
                    <h3>Conduct Activities</h3>
                    <p>Organizations implement their planned activities and document their implementation.</p>
                </article>
                <article class="workflow-step">
                    <span class="workflow-number">05</span>
                    <h3>Submit Narrative Report</h3>
                    <p>Organizations submit narrative reports, supporting photographs, and optional attendance sheets.</p>
                </article>
                <article class="workflow-step">
                    <span class="workflow-number">06</span>
                    <h3>Staged Review and Assessment</h3>
                    <p>The Adviser and Dean review accomplishment reports before OSDW makes the final decision. Organizations can track feedback, revise reports, and submit attendance sheets and photos securely.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="organizations" class="section-block section-light organization-directory-section" data-org-directory>
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">Recognized Student Organizations</h2>
                <p class="section-subtitle">Explore the student organizations of Cagayan State University–Aparri Campus.</p>
            </div>
            <div class="directory-tools" role="search">
                <label class="directory-search">
                    <span class="visually-hidden">Search organizations by name</span>
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" id="organizationSearch" placeholder="Search organizations" autocomplete="off">
                </label>
                <label class="directory-filter">
                    <span class="visually-hidden">Filter organizations by category</span>
                    <select id="organizationCategory">
                        <option value="all">All categories</option>
                        <option value="major">Major Organizations</option>
                        <option value="minor">Minor Organizations</option>
                        <option value="specialized">Specialized Organizations</option>
                    </select>
                </label>
                <p class="directory-count" id="organizationCount" aria-live="polite">{{ $organizations->count() }} organization{{ $organizations->count() === 1 ? '' : 's' }}</p>
            </div>

            <div class="organization-directory-grid" id="organizationDirectoryGrid">
                @forelse($organizations as $organization)
                    @php
                        $organizationCategory = match ($organization->type) {
                            'Major Student Organization' => 'major',
                            'Minor Student Organization' => 'minor',
                            'Specialized Student Organization' => 'specialized',
                            default => 'other',
                        };
                        $organizationCategoryLabel = match ($organizationCategory) {
                            'major' => 'Major Organization',
                            'minor' => 'Minor Organization',
                            'specialized' => 'Specialized Organization',
                            default => $organization->type ?: 'Student Organization',
                        };
                    @endphp
                    <article class="organization-directory-card" data-organization-card data-org-name="{{ strtolower($organization->name) }}" data-org-category="{{ $organizationCategory }}">
                        <div class="organization-card-topline">
                            @if($organization->logo_url)
                                <img src="{{ $organization->logo_url }}" alt="{{ $organization->name }} logo" class="organization-card-logo" loading="lazy" decoding="async">
                            @else
                                <span class="organization-card-logo organization-card-logo-fallback" aria-hidden="true"><i class="fa-solid fa-people-group"></i></span>
                            @endif
                            <span class="organization-card-category">{{ $organizationCategoryLabel }}</span>
                        </div>
                        <h3>{{ $organization->name }}</h3>
                        <p class="organization-card-college"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i>{{ $organization->college ?: 'CSU Aparri' }}</p>
                        <a href="{{ route('public.orgchart', ['organization' => $organization->id]) }}" class="organization-card-link">
                            View organization details <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </article>
                @empty
                    <div class="directory-empty-state" id="organizationEmptyState">
                        <i class="fa-solid fa-building-circle-exclamation" aria-hidden="true"></i>
                        <h3>No recognized organizations to display</h3>
                        <p>Organization listings will appear here when active records are available.</p>
                    </div>
                @endforelse
            </div>
            @if($organizations->isNotEmpty())
                <div class="directory-empty-state" id="organizationNoResults" hidden>
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <h3>No matching organizations</h3>
                    <p>Try a different search term or category.</p>
                </div>
            @endif
            <div class="directory-footer-action">
                <a href="{{ route('public.orgchart') }}" class="btn-directory-all">Explore the full organization chart <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        </div>
    </section>

    <section id="explore" class="section-block section-explore">
        <div class="container">
            <div class="section-header">
                <h2 class="section-title">Get Started with OrgTrack</h2>
                <p class="section-subtitle">Discover the platform and access your organization's monitoring records.</p>
            </div>
            <div class="row g-4">
                <div class="col-md-6 col-lg-4">
                    <div class="feat-card">
                        <h5 class="feat-title">Explore OrgTrack</h5>
                        <p class="feat-desc">Learn how OrgTrack helps student organizations organize their activities and documentation.</p>
                        <a href="#" class="btn-feat btn-feat-teal" data-bs-toggle="modal" data-bs-target="#learnMoreModal">Learn More</a>
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feat-card">
                        <h5 class="feat-title">Access Your Account</h5>
                        <p class="feat-desc">Sign in to manage your organization's GPOA, activity requests, and reports.</p>
                        @guest
                            <a href="{{ route('login') }}" class="btn-feat btn-feat-amber" data-login-modal-open>Sign In</a>
                        @else
                            <a href="{{ route('dashboard') }}" class="btn-feat btn-feat-amber">Open Dashboard</a>
                        @endguest
                    </div>
                </div>
                <div class="col-md-6 col-lg-4">
                    <div class="feat-card">
                        <h5 class="feat-title">Track Your Activities</h5>
                        <p class="feat-desc">Access your organization's activity monitoring records and track submission progress.</p>
                        @guest
                            <a href="{{ route('login') }}" class="btn-feat btn-feat-amber" data-login-modal-open>Access OrgTrack</a>
                        @endguest
                        @auth
                            <a href="{{ route('activity-monitor.index') }}" class="btn-feat btn-feat-amber">Access OrgTrack</a>
                        @endauth
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ========================================================
         FOOTER
    ======================================================== --}}
    <footer id="contact" class="site-footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-4 col-md-6 mb-4">
                    <div class="footer-brand"><img src="{{ asset('images/orgTracklogo.png') }}" alt="" loading="lazy"><span>OrgTrack</span></div>
                    <p class="footer-desc">
                        Campus Student Organization Narrative & Summary Reports.<br>
                        A centralized platform for student organization submissions, activity tracking, and OSDW review at CSU Aparri.
                    </p>
                </div>
                <div class="col-lg-4 col-md-6 mb-4">
                    <p class="footer-contact-title">Explore</p>
                    <ul class="footer-nav-links">
                        <li><a href="#top" class="footer-link">Home</a></li>
                        <li><a href="#features" class="footer-link">Features</a></li>
                        <li><a href="#about" class="footer-link">About</a></li>
                        <li><a href="#how-it-works" class="footer-link">How It Works</a></li>
                        <li><a href="#organizations" class="footer-link">Organization Chart</a></li>
                    </ul>
                </div>
                <div class="col-lg-4 col-md-6 mb-4">
                    <p class="footer-contact-title">Contact Us</p>
                    <p class="mb-1"><i class="fas fa-envelope me-2"></i>
                        <a href="mailto:osdwcsuaparri@gmail.com" class="footer-link">osdwcsuaparri@gmail.com</a>
                    </p>
                    <p class="mb-1 footer-campus-name">Cagayan State University–Aparri Campus</p>
                    <p class="mb-0"><i class="fa-brands fa-facebook"></i>
                        <a href="https://www.facebook.com/CSUAparri-OSDW" class="footer-link" target="_blank">CSUAparri-OSDW</a>
                    </p>
                </div>
            </div>
            <hr class="footer-hr">
            <div class="footer-bottom">
                <p class="footer-copy">&copy; {{ date('Y') }} OrgTrack - Campus Student Organization Narrative and Summary Reports. All Rights Reserved.</p>
                <a href="{{ route('terms.accept') }}" class="footer-link">Terms of Use</a>
            </div>
        </div>
    </footer>

    {{-- About OrgTrack Modal --}}
    <div class="modal fade" id="learnMoreModal" tabindex="-1" aria-labelledby="learnMoreModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title" id="learnMoreModalLabel">About OrgTrack</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body about-modal-body">
                    <div class="about-modal-section">
                        <h6 class="about-section-title">What is OrgTrack?</h6>
                        <p class="about-copy">OrgTrack is a centralized monitoring and tracking platform that supports the Office of Student Development and Welfare (OSDW) at Cagayan State University–Aparri. It helps organize General Plans of Action, planned activities, activity requests, communication letters, narrative reports, and monitoring records.</p>
                    </div>

                    <div class="about-modal-section">
                        <h6 class="about-section-title">Key Features</h6>
                        <ul class="about-feature-list">
                            <li><strong>GPOA and Activities:</strong> Submit a GPOA and encode or import planned activities.</li>
                            <li><strong>Activity Requests:</strong> Record activity details and submit signed communication letters.</li>
                            <li><strong>Narrative Reports:</strong> Submit reports, supporting photographs, and optional attendance sheets.</li>
                            <li><strong>Monitoring:</strong> Track activity implementation, document status, and report progress.</li>
                            <li><strong>OSDW Assessment:</strong> Review reports, request revisions when necessary, and record compliance results.</li>
                            <li><strong>Accreditation:</strong> Submit annual requirement evidence, follow staged reviews, and view final organization performance results.</li>
                            <li><strong>Organized Records:</strong> Access documents through the application's authorized features.</li>
                        </ul>
                    </div>

                    <div class="about-modal-section">
                        <h6 class="about-section-title">Why OrgTrack</h6>
                        <p class="about-copy">OrgTrack provides a structured place for organizations and OSDW to follow activity documentation and monitoring information.</p>
                    </div>

                    <div class="about-modal-section about-team-section">
                        <h6 class="about-section-title">Development Team</h6>
                        <p class="about-team-intro">OrgTrack was developed by student developers of CSU - Aparri.</p>

                        <div class="development-team-grid">
                            <div class="development-team-card">
                                <p class="development-team-role">Project Leader</p>
                                <p class="development-team-name">Unciano Jade</p>
                            </div>
                            <div class="development-team-card">
                                <p class="development-team-role">Developer</p>
                                <p class="development-team-name">Lovidorial Christian Paolo</p>
                            </div>
                            <div class="development-team-card">
                                <p class="development-team-role">UI/UX Designer</p>
                                <p class="development-team-name">Villena Adrian</p>
                            </div>
                        </div>

                        <p class="about-team-credit">
                            &copy; {{ date('Y') }} - Developed with care for campus community
                        </p>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    @guest
        @php
            $forgotPasswordModal = request()->query('orgtrack_modal') === 'forgot-password';
            $loginModalShouldOpen = $forgotPasswordModal
                || $errors->any()
                || in_array(session('status'), ['identity-verification-sent', 'identity-verification-throttled'], true)
                || session()->has('verification-error');
        @endphp
        <div id="login-modal"
             class="login-modal"
             data-login-modal
             data-open-on-load="{{ $loginModalShouldOpen ? 'true' : 'false' }}"
             data-initial-mode="{{ $forgotPasswordModal ? 'forgot-password' : 'login' }}"
             data-captcha-url="{{ route('login.captcha.refresh') }}"
             aria-hidden="true"
             hidden>
            <div class="login-modal__backdrop" data-login-modal-backdrop aria-hidden="true"></div>
            <section class="login-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="login-modal-title" aria-describedby="login-modal-description" tabindex="-1">
                <button type="button" class="login-modal__close" data-login-modal-close aria-label="Close sign-in dialog">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m6 6 12 12M18 6 6 18"/>
                    </svg>
                </button>

                <div class="login-modal__brand">
                    <img src="{{ asset('images/loginright.jpg') }}" alt="Cagayan State University - Aparri Office of Student Development and Welfare">
                </div>

                <div class="login-modal__content">
                    <header class="login-modal__header">
                        <img src="{{ asset('images/orgTracklogo.png') }}" alt="OrgTrack logo" class="login-modal__logo">
                        <h2 id="login-modal-title">{{ $forgotPasswordModal ? 'Reset your password' : 'Welcome Back' }}</h2>
                        <p id="login-modal-description">{{ $forgotPasswordModal ? "Enter your email address and we'll send you a password reset link." : 'Sign in to access your organization workspace.' }}</p>
                    </header>

                    <div class="login-modal__view" data-login-view="login" @if ($forgotPasswordModal) hidden @endif>
                        @if (session('status') === 'identity-verification-sent')
                            <p class="login-modal__status" role="status">A verification link has been sent to {{ session('verification_email') }}. Check your inbox to continue.</p>
                        @elseif (session('status') === 'identity-verification-throttled')
                            <p class="login-modal__status" role="status">A verification email was recently requested. Please check your inbox or try again shortly.</p>
                        @elseif (session('verification-error'))
                            <p class="login-modal__error" role="alert">{{ session('verification-error') }}</p>
                        @endif

                        @error('role')
                            <p class="login-modal__error" role="alert">{{ $message }}</p>
                        @enderror

                        <form id="login-modal-form" class="login-modal__form" method="POST" action="{{ route('login') }}">
                            @csrf
                            <div class="login-modal__field">
                                <label for="login-modal-email">Email address</label>
                                <input id="login-modal-email"
                                       name="email"
                                       type="email"
                                       value="{{ old('email') }}"
                                       autocomplete="username"
                                       inputmode="email"
                                       required
                                       autofocus
                                       @if (!$forgotPasswordModal && $errors->has('email')) aria-invalid="true" aria-describedby="login-modal-email-error" @endif>
                                @if (!$forgotPasswordModal && $errors->has('email'))
                                    <p id="login-modal-email-error" class="login-modal__field-error" role="alert">{{ $errors->first('email') }}</p>
                                @endif
                            </div>

                            <div class="login-modal__field">
                                <label for="login-modal-password">Password</label>
                                <div class="login-modal__password">
                                    <input id="login-modal-password"
                                           name="password"
                                           type="password"
                                           autocomplete="current-password"
                                           required
                                           @if ($errors->has('password')) aria-invalid="true" aria-describedby="login-modal-password-error" @endif>
                                    <button type="button" class="login-modal__password-toggle" data-password-toggle aria-label="Show password" aria-pressed="false">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/>
                                            <circle cx="12" cy="12" r="2.5"/>
                                        </svg>
                                    </button>
                                </div>
                                @error('password')
                                    <p id="login-modal-password-error" class="login-modal__field-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="login-modal__form-links">
                                <label class="login-modal__remember" for="login-modal-remember">
                                    <input id="login-modal-remember" type="checkbox" name="remember" value="1" @checked(old('remember'))>
                                    <span>Remember me</span>
                                </label>
                                <a href="{{ route('password.request') }}" data-forgot-password-open>Forgot password?</a>
                            </div>

                            <div class="login-modal__captcha">
                                <div class="login-modal__captcha-heading">
                                    <label for="login-modal-captcha-input">Security check</label>
                                    <div class="login-modal__captcha-actions">
                                        <span id="login-modal-captcha" class="login-modal__captcha-code" aria-label="Security code">Loading…</span>
                                        <button type="button" data-captcha-refresh>Refresh code</button>
                                    </div>
                                </div>
                                <input id="login-modal-captcha-input"
                                       name="captcha"
                                       type="text"
                                       autocomplete="off"
                                       autocapitalize="characters"
                                       required
                                       @if ($errors->has('captcha')) aria-invalid="true" aria-describedby="login-modal-captcha-error" @endif>
                                <p class="login-modal__field-error" data-captcha-status role="status" aria-live="polite"></p>
                                @error('captcha')
                                    <p id="login-modal-captcha-error" class="login-modal__field-error" role="alert">{{ $message }}</p>
                                @enderror
                            </div>

                            <button type="submit" class="login-modal__submit" data-login-submit disabled>
                                <span data-submit-label>Sign in</span>
                                <span class="login-modal__spinner" data-submit-spinner hidden aria-hidden="true"></span>
                            </button>
                        </form>
                    </div>

                    <div class="login-modal__view" data-login-view="forgot-password" @unless ($forgotPasswordModal) hidden @endunless>
                        @if ($forgotPasswordModal && session('status'))
                            <p class="login-modal__status" role="status">{{ session('status') }}</p>
                        @endif

                        <form id="password-reset-modal-form" class="login-modal__form" method="POST" action="{{ route('password.email') }}">
                            @csrf
                            <div class="login-modal__field">
                                <label for="password-reset-modal-email">Email address</label>
                                <input id="password-reset-modal-email"
                                       name="email"
                                       type="email"
                                       value="{{ old('email') }}"
                                       autocomplete="email"
                                       inputmode="email"
                                       required
                                       @if ($forgotPasswordModal && $errors->has('email')) aria-invalid="true" aria-describedby="password-reset-modal-email-error" @endif>
                                @if ($forgotPasswordModal && $errors->has('email'))
                                    <p id="password-reset-modal-email-error" class="login-modal__field-error" role="alert">{{ $errors->first('email') }}</p>
                                @endif
                            </div>

                            <button type="submit" class="login-modal__submit" data-reset-submit>
                                <span data-reset-submit-label>Send Reset Link</span>
                                <span class="login-modal__spinner" data-reset-submit-spinner hidden aria-hidden="true"></span>
                            </button>
                        </form>

                        <button type="button" class="login-modal__view-toggle" data-login-view-toggle>Back to sign in</button>
                    </div>

                    <footer class="login-modal__footer">
                        <span>OrgTrack</span>
                        <span>Cagayan State University - Aparri</span>
                    </footer>
                </div>
            </section>
        </div>
    @endguest

    {{-- Scripts --}}
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    @vite(['resources/js/app.js'])
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const sectionIds = ['top', 'features', 'about', 'how-it-works', 'organizations'];
            const sections = sectionIds.map((id) => document.getElementById(id)).filter(Boolean);
            const updateActiveLinks = (activeId) => {
                document.querySelectorAll('.nav-link[href^="#"], .mobile-nav-link[href^="#"]').forEach((link) => {
                    link.classList.toggle('is-active', link.getAttribute('href') === `#${activeId}`);
                });
            };

            if (!('IntersectionObserver' in window)) return;

            const observer = new IntersectionObserver((entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];

                if (visible) updateActiveLinks(visible.target.id);
            }, {
                rootMargin: '-76px 0px -55% 0px',
                threshold: [0, .15, .35, .6],
            });

            sections.forEach((section) => observer.observe(section));
        });

        document.addEventListener('DOMContentLoaded', function () {
            const search = document.getElementById('organizationSearch');
            const category = document.getElementById('organizationCategory');
            const count = document.getElementById('organizationCount');
            const noResults = document.getElementById('organizationNoResults');
            const cards = [...document.querySelectorAll('[data-organization-card]')];

            const filterOrganizations = () => {
                const query = search.value.trim().toLocaleLowerCase();
                const selectedCategory = category.value;
                let visibleCount = 0;

                cards.forEach((card) => {
                    const matchesName = card.dataset.orgName.includes(query);
                    const matchesCategory = selectedCategory === 'all' || card.dataset.orgCategory === selectedCategory;
                    const visible = matchesName && matchesCategory;
                    card.hidden = !visible;
                    if (visible) visibleCount++;
                });

                count.textContent = `${visibleCount} organization${visibleCount === 1 ? '' : 's'}`;
                noResults.hidden = visibleCount > 0;
            };

            if (search && category && count && noResults) {
                search.addEventListener('input', filterOrganizations);
                category.addEventListener('change', filterOrganizations);
            }
        });

        document.addEventListener('DOMContentLoaded', function () {
            if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

            const revealItems = document.querySelectorAll('.benefit-item, .about-highlight, .workflow-step, .organization-directory-card, .feat-card');
            document.documentElement.classList.add('reveal-ready');
            const revealObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                });
            }, { threshold: 0.12 });

            revealItems.forEach((item) => revealObserver.observe(item));
        });

        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.querySelector('[data-login-modal]');
            if (!modal) return;

            const dialog = modal.querySelector('[role="dialog"]');
            const form = modal.querySelector('#login-modal-form');
            const emailInput = modal.querySelector('#login-modal-email');
            const passwordInput = modal.querySelector('#login-modal-password');
            const captchaCode = modal.querySelector('#login-modal-captcha');
            const captchaInput = modal.querySelector('#login-modal-captcha-input');
            const captchaStatus = modal.querySelector('[data-captcha-status]');
            const captchaRefresh = modal.querySelector('[data-captcha-refresh]');
            const submitButton = modal.querySelector('[data-login-submit]');
            const submitLabel = modal.querySelector('[data-submit-label]');
            const submitSpinner = modal.querySelector('[data-submit-spinner]');
            const loginView = modal.querySelector('[data-login-view="login"]');
            const passwordResetView = modal.querySelector('[data-login-view="forgot-password"]');
            const passwordResetForm = modal.querySelector('#password-reset-modal-form');
            const passwordResetEmail = modal.querySelector('#password-reset-modal-email');
            const resetSubmitButton = modal.querySelector('[data-reset-submit]');
            const resetSubmitLabel = modal.querySelector('[data-reset-submit-label]');
            const resetSubmitSpinner = modal.querySelector('[data-reset-submit-spinner]');
            const modalTitle = modal.querySelector('#login-modal-title');
            const modalDescription = modal.querySelector('#login-modal-description');
            const initialMode = modal.dataset.initialMode === 'forgot-password' ? 'forgot-password' : 'login';

            let returnFocusTo = null;
            let backgroundState = [];
            let previousBodyOverflow = '';
            let captchaReady = false;
            let captchaLoading = false;
            let currentMode = initialMode;

            const visibleLoginTrigger = () => [...document.querySelectorAll('[data-login-modal-open]')]
                .find((element) => element.getClientRects().length > 0);

            const updateModalUrl = (mode) => {
                const url = new URL(window.location.href);
                if (mode === 'forgot-password') {
                    url.searchParams.set('orgtrack_modal', 'forgot-password');
                } else {
                    url.searchParams.delete('orgtrack_modal');
                }

                window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`);
            };

            const setMode = (mode) => {
                currentMode = mode;
                const showingPasswordReset = mode === 'forgot-password';
                loginView.hidden = showingPasswordReset;
                passwordResetView.hidden = !showingPasswordReset;
                modalTitle.textContent = showingPasswordReset ? 'Reset your password' : 'Welcome Back';
                modalDescription.textContent = showingPasswordReset
                    ? "Enter your email address and we'll send you a password reset link."
                    : 'Sign in to access your organization workspace.';
                updateModalUrl(mode);
            };

            const setBackgroundInert = () => {
                previousBodyOverflow = document.body.style.overflow;
                document.body.classList.add('login-modal-open');
                backgroundState = [...document.body.children]
                    .filter((element) => element !== modal && element.tagName !== 'SCRIPT')
                    .map((element) => ({
                        element,
                        hadInert: element.hasAttribute('inert'),
                        ariaHidden: element.getAttribute('aria-hidden'),
                    }));

                backgroundState.forEach(({ element }) => {
                    element.setAttribute('inert', '');
                    element.setAttribute('aria-hidden', 'true');
                });
            };

            const restoreBackground = () => {
                backgroundState.forEach(({ element, hadInert, ariaHidden }) => {
                    if (!hadInert) element.removeAttribute('inert');
                    if (ariaHidden === null) {
                        element.removeAttribute('aria-hidden');
                    } else {
                        element.setAttribute('aria-hidden', ariaHidden);
                    }
                });

                backgroundState = [];
                document.body.classList.remove('login-modal-open');
                document.body.style.overflow = previousBodyOverflow;
            };

            const refreshCaptcha = async () => {
                if (captchaLoading) return;

                captchaLoading = true;
                captchaReady = false;
                submitButton.disabled = true;
                captchaRefresh.disabled = true;
                captchaStatus.textContent = 'Loading security code…';
                captchaCode.textContent = '…';
                captchaInput.value = '';

                try {
                    const response = await fetch(modal.dataset.captchaUrl, {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: { Accept: 'application/json' },
                    });

                    if (!response.ok) {
                        throw new Error('Unable to load the security code. Please refresh it and try again.');
                    }

                    const data = await response.json();
                    if (typeof data.captcha !== 'string' || !/^[A-HJ-KM-NP-Z2-9]{5}$/.test(data.captcha)) {
                        throw new Error('Unable to load the security code. Please refresh it and try again.');
                    }

                    captchaCode.textContent = data.captcha;
                    captchaStatus.textContent = '';
                    captchaReady = true;
                    submitButton.disabled = false;
                } catch (error) {
                    captchaStatus.textContent = error instanceof Error
                        ? error.message
                        : 'Unable to load the security code. Please refresh it and try again.';
                } finally {
                    captchaLoading = false;
                    captchaRefresh.disabled = false;
                }
            };

            const openModal = (trigger) => {
                if (!modal.hidden) return;

                returnFocusTo = trigger instanceof HTMLElement
                    ? trigger
                    : visibleLoginTrigger();
                setBackgroundInert();
                modal.hidden = false;
                modal.setAttribute('aria-hidden', 'false');

                requestAnimationFrame(() => {
                    const invalidInput = [...modal.querySelectorAll('[aria-invalid="true"]')]
                        .find((element) => element.getClientRects().length > 0);
                    const initialFocus = currentMode === 'forgot-password' ? passwordResetEmail : emailInput;
                    (invalidInput || initialFocus).focus({ preventScroll: true });
                });

                if (currentMode === 'login' && !captchaReady) refreshCaptcha();
            };

            const closeModal = () => {
                if (modal.hidden) return;

                setMode('login');
                modal.hidden = true;
                modal.setAttribute('aria-hidden', 'true');
                restoreBackground();

                if (returnFocusTo?.isConnected && returnFocusTo.getClientRects().length > 0) {
                    returnFocusTo.focus({ preventScroll: true });
                } else {
                    visibleLoginTrigger()?.focus({ preventScroll: true });
                }
            };

            document.addEventListener('click', (event) => {
                if (!(event.target instanceof Element)) return;
                const trigger = event.target.closest('[data-login-modal-open]');
                if (!trigger || modal.hidden === false) return;

                event.preventDefault();
                openModal(trigger);
            });

            modal.querySelector('[data-login-modal-backdrop]').addEventListener('click', closeModal);
            modal.querySelector('[data-login-modal-close]').addEventListener('click', closeModal);
            captchaRefresh.addEventListener('click', refreshCaptcha);
            modal.querySelector('[data-forgot-password-open]').addEventListener('click', (event) => {
                event.preventDefault();
                if (!passwordResetEmail.value) passwordResetEmail.value = emailInput.value.trim();
                setMode('forgot-password');
                passwordResetEmail.focus({ preventScroll: true });
            });
            modal.querySelector('[data-login-view-toggle]').addEventListener('click', () => {
                if (!emailInput.value) emailInput.value = passwordResetEmail.value;
                setMode('login');
                if (!captchaReady) refreshCaptcha();
                emailInput.focus({ preventScroll: true });
            });

            modal.querySelector('[data-password-toggle]').addEventListener('click', (event) => {
                const button = event.currentTarget;
                const isVisible = passwordInput.type === 'password';
                passwordInput.type = isVisible ? 'text' : 'password';
                button.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
                button.setAttribute('aria-pressed', String(isVisible));
            });

            document.addEventListener('keydown', (event) => {
                if (modal.hidden) return;

                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeModal();
                    return;
                }

                if (event.key !== 'Tab') return;

                const focusable = [...dialog.querySelectorAll('a[href], button:not(:disabled), input:not(:disabled)')]
                    .filter((element) => element.getClientRects().length > 0);
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (!first || !last) return;

                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            });

            form.addEventListener('submit', (event) => {
                if (!captchaReady) {
                    event.preventDefault();
                    captchaStatus.textContent = 'Please wait for the security code to load.';
                    return;
                }

                submitButton.disabled = true;
                submitButton.setAttribute('aria-busy', 'true');
                submitLabel.textContent = 'Signing in…';
                submitSpinner.hidden = false;
            });

            passwordResetForm.addEventListener('submit', () => {
                resetSubmitButton.disabled = true;
                resetSubmitButton.setAttribute('aria-busy', 'true');
                resetSubmitLabel.textContent = 'Sending…';
                resetSubmitSpinner.hidden = false;
            });

            if (modal.dataset.openOnLoad === 'true') {
                openModal(visibleLoginTrigger());
            }
        });
    </script>

</body>
</html>