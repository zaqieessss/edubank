{{-- ========================================================================= --}}
{{-- TEMPORARY PRANK OVERLAY: FULL RED THEME                                   --}}
{{-- Original default Edubank CSS remains completely untouched (commit 0a19c12).--}}
{{-- ========================================================================= --}}
<style id="edubank-red-prank">
    @keyframes edubankRedPulse {
        0%   { background-position: 0% 50%; }
        50%  { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }

    /* 1. Full Red Background Canvas */
    html,
    body,
    .mobile-canvas {
        background: linear-gradient(
            135deg,
            #7f1d1d 0%,
            #991b1b 35%,
            #dc2626 70%,
            #b91c1c 100%
        ) !important;
        background-size: 250% 250% !important;
        animation: edubankRedPulse 6s ease infinite !important;
        color: #fff5f5 !important;
    }

    /* 2. Full Red Cards, Sidebar, Navbar & Containers (High Contrast White Text) */
    header,
    aside,
    nav,
    .bg-white,
    .bg-\[\#F8FAFC\],
    .bg-\[\#F0F4F8\],
    .bg-slate-50,
    .bg-slate-50\/80,
    .glass-dock {
        background: linear-gradient(
            145deg,
            rgba(185, 28, 28, 0.94) 0%,
            rgba(220, 38, 38, 0.92) 100%
        ) !important;
        border-color: rgba(254, 202, 202, 0.45) !important;
        color: #ffffff !important;
        box-shadow: 0 10px 28px -6px rgba(69, 10, 10, 0.45) !important;
    }

    /* 3. Ensure All Dark Text Turns Clean Readable White/Rose Tint on Red */
    h1, h2, h3, h4, h5, h6,
    p, span, label, a, td, th, li,
    .text-slate-900,
    .text-slate-800,
    .text-slate-700,
    .text-slate-600,
    .text-slate-500,
    .text-slate-400,
    .text-blue-600,
    .text-blue-700,
    .text-indigo-600,
    .text-emerald-600 {
        color: #ffffff !important;
    }

    /* 4. Inputs & Form Fields Inside Red Theme */
    input,
    select,
    textarea {
        background-color: rgba(127, 29, 29, 0.78) !important;
        border-color: rgba(252, 165, 165, 0.65) !important;
        color: #ffffff !important;
    }
    input::placeholder,
    textarea::placeholder {
        color: rgba(254, 202, 202, 0.75) !important;
    }

    /* 5. Buttons, Hero Cards & Virtual Debit Card -> Deep Crimson Red */
    .bg-blue-600,
    .bg-indigo-600,
    .bg-emerald-600,
    .from-slate-900,
    .from-blue-600,
    .from-blue-700,
    .from-\[\#1E3A8A\] {
        background: linear-gradient(135deg, #450a0a 0%, #991b1b 50%, #ef4444 100%) !important;
        border-color: rgba(254, 202, 202, 0.6) !important;
        color: #ffffff !important;
    }

    .bg-blue-50,
    .bg-indigo-50,
    .bg-emerald-50,
    .bg-amber-50,
    .bg-rose-50 {
        background: rgba(127, 29, 29, 0.7) !important;
        border-color: rgba(252, 165, 165, 0.5) !important;
        color: #ffffff !important;
    }

    /* 6. Red Top Pulse Strip */
    body::before {
        content: "";
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: linear-gradient(90deg, #dc2626, #fca5a5, #ef4444, #991b1b, #dc2626);
        background-size: 200% 100%;
        animation: edubankRedPulse 2.5s linear infinite;
        z-index: 99999;
        pointer-events: none;
    }
</style>
