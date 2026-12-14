{{-- ========================================================================= --}}
{{-- TEMPORARY PRANK OVERLAY: RAINBOW GRADIENT THEME                           --}}
{{-- Original Edubank CSS remains completely untouched.                        --}}
{{-- ========================================================================= --}}
<style id="edubank-rainbow-prank">
    @keyframes edubankRainbowFlow {
        0%   { background-position: 0% 50%; }
        50%  { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }

    /* 1. Animated Rainbow Gradient Page Canvas */
    html,
    body,
    .mobile-canvas {
        background: linear-gradient(
            135deg,
            #ff595e 0%,
            #ff924c 16%,
            #ffca3a 33%,
            #8ac926 50%,
            #1982c4 68%,
            #6a4c93 85%,
            #ff595e 100%
        ) !important;
        background-size: 350% 350% !important;
        animation: edubankRainbowFlow 9s ease infinite !important;
    }

    /* 2. Soft Frosted Rainbow-Tinted Cards & Navigation Bars (Text Remains Readable) */
    header,
    aside,
    .bg-white,
    .bg-\[\#F8FAFC\],
    .glass-dock {
        background: linear-gradient(
            135deg,
            rgba(255, 255, 255, 0.90) 0%,
            rgba(254, 249, 195, 0.88) 33%,
            rgba(224, 242, 254, 0.88) 66%,
            rgba(243, 232, 255, 0.90) 100%
        ) !important;
        backdrop-filter: blur(10px) !important;
        border-color: rgba(255, 255, 255, 0.75) !important;
        box-shadow: 0 8px 28px -6px rgba(106, 76, 147, 0.22) !important;
    }

    /* 3. Primary Hero Banners, Virtual Cards & Action Buttons -> Vibrant Rainbow */
    .bg-blue-600,
    .bg-indigo-600,
    .from-slate-900,
    .from-blue-600,
    .from-blue-700,
    .from-\[\#1E3A8A\] {
        background: linear-gradient(
            120deg,
            #ef4444 0%,
            #f97316 20%,
            #eab308 38%,
            #22c55e 56%,
            #06b6d4 72%,
            #6366f1 86%,
            #ec4899 100%
        ) !important;
        background-size: 260% 260% !important;
        animation: edubankRainbowFlow 6s ease infinite !important;
        border-color: rgba(255, 255, 255, 0.45) !important;
        color: #ffffff !important;
        text-shadow: 0 1px 4px rgba(15, 23, 42, 0.35);
    }

    /* 4. Sidebar Active Item & Accent Badges */
    .bg-blue-50,
    .bg-indigo-50,
    .bg-emerald-50 {
        background: linear-gradient(90deg, rgba(255, 89, 94, 0.16), rgba(255, 202, 58, 0.16), rgba(25, 130, 196, 0.16), rgba(106, 76, 147, 0.16)) !important;
        border-color: rgba(236, 72, 153, 0.35) !important;
    }

    /* 5. Rainbow Accent Top Bar Indicator */
    body::before {
        content: "";
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: linear-gradient(90deg, #ff0000, #ff7f00, #ffff00, #00ff00, #0000ff, #4b0082, #9400d3, #ff0000);
        background-size: 200% 100%;
        animation: edubankRainbowFlow 3s linear infinite;
        z-index: 99999;
        pointer-events: none;
    }
</style>
