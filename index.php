<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TagSafe | Secure QR Contact</title>
    <?php tagsafeHeadAssets(); ?>
    <style>
        .ts-v2-page {
            background:
                radial-gradient(circle at 8% 8%, rgba(45, 196, 255, 0.22), transparent 32%),
                radial-gradient(circle at 92% 2%, rgba(118, 86, 255, 0.16), transparent 30%),
                linear-gradient(180deg, #040d24 0%, #040a1d 100%);
        }

        .ts-v2-main {
            position: relative;
            overflow: hidden;
        }

        .ts-v2-main::before {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background:
                repeating-linear-gradient(
                    90deg,
                    transparent 0,
                    transparent 56px,
                    rgba(77, 142, 228, 0.09) 57px
                ),
                repeating-linear-gradient(
                    180deg,
                    transparent 0,
                    transparent 56px,
                    rgba(77, 142, 228, 0.09) 57px
                );
            mask-image: radial-gradient(circle at 55% 28%, rgba(0, 0, 0, 0.95), transparent 82%);
        }

        .ts-v2-hero {
            padding: 42px 0 24px;
            position: relative;
        }

        .ts-v2-shell {
            position: relative;
            border-radius: 22px;
            border: 1px solid rgba(107, 173, 255, 0.35);
            background: linear-gradient(145deg, rgba(5, 19, 43, 0.92), rgba(4, 13, 30, 0.84));
            box-shadow: 0 24px 50px rgba(1, 6, 17, 0.55);
            overflow: hidden;
            padding: 24px;
        }

        .ts-v2-shell::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 22% 20%, rgba(42, 208, 255, 0.22), transparent 34%);
            pointer-events: none;
        }

        .ts-v2-privacy {
            position: absolute;
            top: 10px;
            left: 8px;
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            letter-spacing: 6px;
            font-size: clamp(2rem, 8vw, 5.7rem);
            font-weight: 700;
            color: rgba(124, 212, 255, 0.12);
            user-select: none;
        }

        .ts-v2-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
            align-items: center;
            position: relative;
            z-index: 1;
        }

        .ts-v2-eyebrow {
            display: inline-flex;
            border-radius: 999px;
            border: 1px solid rgba(91, 203, 255, 0.45);
            color: #c4f2ff;
            background: rgba(9, 98, 158, 0.28);
            padding: 4px 11px;
            font-size: 12px;
            font-weight: 600;
        }

        .ts-v2-title {
            margin: 14px 0 0;
            line-height: 0.98;
            font-size: clamp(2rem, 6vw, 4.8rem);
            color: #f4faff;
        }

        .ts-v2-sub {
            margin: 14px 0 0;
            color: #b6d8f1;
            max-width: 52ch;
            font-size: clamp(1rem, 1.7vw, 1.25rem);
        }

        .ts-v2-actions {
            margin-top: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .ts-v2-actions .ts-btn-primary {
            background: linear-gradient(120deg, #21ddff 0%, #2ea8ff 100%);
            color: #072445;
            box-shadow: 0 0 0 1px rgba(153, 241, 255, 0.65), 0 0 25px rgba(33, 221, 255, 0.35);
        }

        .ts-v2-actions .ts-btn-outline {
            border-color: rgba(108, 213, 255, 0.5);
            color: #b8f2ff;
            background: rgba(5, 28, 54, 0.68);
        }

        .ts-v2-visual {
            position: relative;
            border-radius: 18px;
            overflow: hidden;
            border: 1px solid rgba(115, 187, 255, 0.4);
            min-height: 320px;
            background: rgba(8, 29, 55, 0.8);
            box-shadow: inset 0 0 0 1px rgba(178, 226, 255, 0.1);
        }

        .ts-v2-visual img {
            width: 100%;
            height: 100%;
            min-height: 320px;
            object-fit: cover;
            display: block;
        }

        .ts-v2-scan {
            position: absolute;
            left: 8%;
            width: 84%;
            height: 3px;
            top: 18%;
            border-radius: 999px;
            background: linear-gradient(90deg, transparent, rgba(118, 244, 255, 0.98), transparent);
            box-shadow: 0 0 24px rgba(47, 216, 255, 0.8);
            animation: ts-v2-scan 3.7s ease-in-out infinite;
        }

        .ts-v2-flag {
            position: absolute;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            border-radius: 999px;
            border: 1px solid rgba(115, 213, 255, 0.48);
            background: rgba(5, 30, 56, 0.76);
            color: #ccf7ff;
            padding: 7px 12px;
            font-size: 12px;
            backdrop-filter: blur(8px);
        }

        .ts-v2-flag.top { left: -16px; top: 24px; }
        .ts-v2-flag.mid { right: -14px; top: 48%; }
        .ts-v2-flag.low { left: -8px; bottom: 20px; }

        .ts-v2-stats {
            margin-top: 14px;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
        }

        .ts-v2-stat {
            border-radius: 14px;
            border: 1px solid rgba(112, 184, 255, 0.34);
            background: rgba(7, 24, 47, 0.8);
            padding: 12px 14px;
        }

        .ts-v2-stat strong {
            display: block;
            color: #ecf9ff;
            font-size: 1rem;
            line-height: 1.1;
        }

        .ts-v2-stat span {
            display: block;
            margin-top: 4px;
            color: #9bc5dd;
            font-size: 12px;
        }

        .ts-v2-block {
            padding: 36px 0 14px;
        }

        .ts-v2-head {
            text-align: center;
            margin-bottom: 16px;
        }

        .ts-v2-head h2 {
            margin: 0;
            color: #f3faff;
            font-size: clamp(1.4rem, 3vw, 2.3rem);
        }

        .ts-v2-head p {
            margin: 8px 0 0;
            color: #9ec4dc;
        }

        .ts-v2-feature-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .ts-v2-feature {
            border-radius: 16px;
            border: 1px solid rgba(112, 190, 255, 0.33);
            background: linear-gradient(145deg, rgba(8, 30, 58, 0.84), rgba(5, 19, 40, 0.8));
            padding: 16px;
        }

        .ts-v2-feature h3 {
            margin: 0;
            color: #ecf8ff;
            font-size: 1rem;
        }

        .ts-v2-feature p {
            margin: 7px 0 0;
            color: #9fc8df;
            font-size: 0.92rem;
        }

        .ts-v2-steps {
            margin-top: 16px;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .ts-v2-step {
            border-radius: 14px;
            border: 1px solid rgba(105, 185, 255, 0.3);
            background: rgba(6, 24, 48, 0.82);
            padding: 14px;
            text-align: center;
        }

        .ts-v2-step .num {
            color: #6ee8ff;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .ts-v2-step p {
            margin: 6px 0 0;
            color: #cde8f7;
            font-size: 0.92rem;
        }

        .ts-v2-proof {
            padding: 8px 0 14px;
        }

        .ts-v2-proof-strip {
            border-radius: 16px;
            border: 1px solid rgba(109, 186, 255, 0.32);
            background: linear-gradient(125deg, rgba(8, 27, 53, 0.9), rgba(7, 19, 38, 0.88));
            padding: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            justify-content: center;
        }

        .ts-v2-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 12px;
            border-radius: 999px;
            border: 1px solid rgba(116, 204, 255, 0.4);
            background: rgba(7, 35, 64, 0.8);
            color: #d4f4ff;
            font-size: 12px;
            font-weight: 600;
        }

        .ts-v2-showcase {
            padding: 32px 0 8px;
        }

        .ts-v2-showcase-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .ts-v2-scene {
            border-radius: 16px;
            border: 1px solid rgba(108, 186, 255, 0.33);
            background: linear-gradient(160deg, rgba(7, 25, 49, 0.86), rgba(4, 16, 32, 0.9));
            overflow: hidden;
        }

        .ts-v2-scene img {
            width: 100%;
            aspect-ratio: 16 / 10;
            object-fit: cover;
            display: block;
            border-bottom: 1px solid rgba(120, 203, 255, 0.23);
        }

        .ts-v2-scene-body {
            padding: 14px;
        }

        .ts-v2-scene h3 {
            margin: 0;
            font-size: 1rem;
            color: #eef9ff;
        }

        .ts-v2-scene p {
            margin: 7px 0 0;
            color: #9ec7df;
            font-size: 0.92rem;
        }

        .ts-v2-compare {
            padding: 34px 0 8px;
        }

        .ts-v2-compare-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .ts-v2-compare-card {
            border-radius: 16px;
            border: 1px solid rgba(103, 177, 246, 0.32);
            padding: 16px;
            background: rgba(7, 22, 44, 0.84);
        }

        .ts-v2-compare-card.good {
            border-color: rgba(96, 232, 255, 0.45);
            box-shadow: inset 0 0 0 1px rgba(96, 232, 255, 0.17);
        }

        .ts-v2-compare-card.risk {
            border-color: rgba(255, 144, 173, 0.45);
            box-shadow: inset 0 0 0 1px rgba(255, 144, 173, 0.13);
        }

        .ts-v2-compare-card h3 {
            margin: 0;
            font-size: 1.04rem;
            color: #f3faff;
        }

        .ts-v2-compare-list {
            margin: 10px 0 0;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 8px;
        }

        .ts-v2-compare-list li {
            border-radius: 10px;
            padding: 8px 10px;
            border: 1px solid rgba(115, 194, 255, 0.2);
            background: rgba(9, 30, 57, 0.62);
            color: #cce5f5;
            font-size: 0.9rem;
        }

        .ts-v2-timeline {
            padding: 34px 0 10px;
        }

        .ts-v2-flow {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
        }

        .ts-v2-flow-card {
            position: relative;
            border-radius: 14px;
            border: 1px solid rgba(104, 182, 252, 0.3);
            background: rgba(8, 25, 48, 0.82);
            padding: 14px;
            min-height: 116px;
        }

        .ts-v2-flow-card .time {
            font-size: 11px;
            letter-spacing: 0.5px;
            color: #70e6ff;
            font-weight: 700;
        }

        .ts-v2-flow-card h4 {
            margin: 8px 0 0;
            font-size: 0.95rem;
            color: #eff8ff;
        }

        .ts-v2-flow-card p {
            margin: 6px 0 0;
            color: #9fc5db;
            font-size: 0.86rem;
        }

        .ts-v2-flow-card::after {
            content: '';
            position: absolute;
            right: -6px;
            top: 50%;
            width: 12px;
            height: 12px;
            border-top: 1px solid rgba(105, 180, 248, 0.35);
            border-right: 1px solid rgba(105, 180, 248, 0.35);
            transform: translateY(-50%) rotate(45deg);
            background: #061c37;
        }

        .ts-v2-flow-card:last-child::after {
            display: none;
        }

        .ts-v2-faq {
            padding: 30px 0 10px;
        }

        .ts-v2-faq-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .ts-v2-faq-item {
            border-radius: 14px;
            border: 1px solid rgba(106, 183, 250, 0.31);
            background: rgba(7, 24, 47, 0.82);
            padding: 0;
            overflow: hidden;
        }

        .ts-v2-faq-item summary {
            list-style: none;
            cursor: pointer;
            font-weight: 600;
            color: #e9f8ff;
            padding: 13px 14px;
        }

        .ts-v2-faq-item summary::-webkit-details-marker {
            display: none;
        }

        .ts-v2-faq-item p {
            margin: 0;
            padding: 0 14px 14px;
            color: #9ec5dc;
            font-size: 0.9rem;
        }

        @keyframes ts-v2-scan {
            0% { top: 16%; opacity: 0.3; }
            40% { opacity: 1; }
            55% { top: 80%; opacity: 0.72; }
            100% { top: 16%; opacity: 0.3; }
        }

        @media (max-width: 980px) {
            .ts-v2-grid,
            .ts-v2-feature-grid,
            .ts-v2-steps,
            .ts-v2-showcase-grid,
            .ts-v2-compare-grid,
            .ts-v2-flow,
            .ts-v2-faq-grid {
                grid-template-columns: 1fr;
            }

            .ts-v2-stats {
                grid-template-columns: 1fr;
            }

            .ts-v2-flow-card::after {
                display: none;
            }

            .ts-v2-flag.top,
            .ts-v2-flag.mid,
            .ts-v2-flag.low {
                position: static;
                margin: 8px 0 0;
                justify-content: center;
            }

            .ts-v2-actions {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
</head>
<body class="ts-page ts-v2-page" data-disable-video-bg>
    <?php tagsafeRenderNavbar('', 'home'); ?>

    <main class="ts-main ts-v2-main">
        <section class="ts-v2-hero">
            <div class="ts-container ts-v2-shell ts-reveal">
                <span class="ts-v2-privacy" aria-hidden="true">PRIVACY</span>
                <div class="ts-v2-grid">
                    <div>
                        <span class="ts-v2-eyebrow">TagSafe Secure Contact</span>
                        <h1 class="ts-v2-title">TagSafe</h1>
                        <p class="ts-v2-sub">Secure QR contact for vehicles and devices. No number sharing, no unsafe exposure.</p>
                        <div class="ts-v2-actions">
                            <a class="ts-btn ts-btn-primary" href="pages/purchase.php">Get Your Tag</a>
                            <a class="ts-btn ts-btn-outline" href="#features">How It Works</a>
                        </div>
                        <div class="ts-v2-stats">
                            <div class="ts-v2-stat"><strong>Privacy Shield</strong><span>Identity-safe routing</span></div>
                            <div class="ts-v2-stat"><strong>Instant Setup</strong><span>Activation in minutes</span></div>
                            <div class="ts-v2-stat"><strong>Live Alerts</strong><span>Calls and messages</span></div>
                        </div>
                    </div>
                    <aside class="ts-v2-visual">
                        <div class="ts-v2-flag top"><i class="fa-solid fa-camera"></i> Scan QR</div>
                        <div class="ts-v2-flag mid"><i class="fa-solid fa-user-shield"></i> Connect Privately</div>
                        <div class="ts-v2-flag low"><i class="fa-solid fa-phone"></i> Secure Redirect</div>
                        <div class="ts-v2-scan" aria-hidden="true"></div>
                        <img src="Gemini_Generated_Image_wtgk2dwtgk2dwtgk.png?v=2" alt="TagSafe secure QR contact scene">
                    </aside>
                </div>
            </div>
        </section>

        <section id="features" class="ts-v2-block">
            <div class="ts-container">
                <div class="ts-v2-head ts-reveal">
                    <h2>Features Grid</h2>
                    <p>Built for secure, fast, real-world recovery communication.</p>
                </div>
                <div class="ts-v2-feature-grid">
                    <article class="ts-v2-feature ts-reveal">
                        <h3>Privacy Shield</h3>
                        <p>Your personal number stays hidden during every interaction.</p>
                    </article>
                    <article class="ts-v2-feature ts-reveal">
                        <h3>Instant Setup</h3>
                        <p>Create tags, activate plans, and start scanning quickly.</p>
                    </article>
                    <article class="ts-v2-feature ts-reveal">
                        <h3>Global Reach</h3>
                        <p>Any smartphone user can scan and contact without an app.</p>
                    </article>
                </div>
                <div class="ts-v2-steps">
                    <article class="ts-v2-step ts-reveal">
                        <span class="num">STEP 01</span>
                        <p>Scan QR On Asset</p>
                    </article>
                    <article class="ts-v2-step ts-reveal">
                        <span class="num">STEP 02</span>
                        <p>Secure Redirect Connects Finder And Owner</p>
                    </article>
                    <article class="ts-v2-step ts-reveal">
                        <span class="num">STEP 03</span>
                        <p>Private Contact Resolves Situation Fast</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="ts-v2-proof">
            <div class="ts-container ts-reveal">
                <div class="ts-v2-proof-strip">
                    <span class="ts-v2-pill"><i class="fa-solid fa-shield-halved"></i> Caller Identity Protected</span>
                    <span class="ts-v2-pill"><i class="fa-solid fa-qrcode"></i> One Scan Access</span>
                    <span class="ts-v2-pill"><i class="fa-solid fa-phone-volume"></i> Anonymous Relay Calls</span>
                    <span class="ts-v2-pill"><i class="fa-solid fa-comment-sms"></i> Secure Message Routing</span>
                    <span class="ts-v2-pill"><i class="fa-solid fa-clock"></i> Fast Owner Response Flow</span>
                </div>
            </div>
        </section>

        <section class="ts-v2-showcase">
            <div class="ts-container">
                <div class="ts-v2-head ts-reveal">
                    <h2>Real-World Recovery Scenes</h2>
                    <p>Designed for vehicles, gadgets, and daily-carry assets.</p>
                </div>
                <div class="ts-v2-showcase-grid">
                    <article class="ts-v2-scene ts-reveal">
                        <img src="assets/images/landing/product-car-tag.png" alt="Vehicle recovery tag scene">
                        <div class="ts-v2-scene-body">
                            <h3>Vehicle Recovery</h3>
                            <p>Finder scans the code and reaches the owner through privacy-safe relay contact.</p>
                        </div>
                    </article>
                    <article class="ts-v2-scene ts-reveal">
                        <img src="assets/images/landing/product-bike-tag.png" alt="Bike tag recovery scene">
                        <div class="ts-v2-scene-body">
                            <h3>Bike Protection</h3>
                            <p>Quick identification flow helps avoid sharing personal contact details publicly.</p>
                        </div>
                    </article>
                    <article class="ts-v2-scene ts-reveal">
                        <img src="assets/images/landing/product-laptop-tag.png" alt="Laptop asset recovery scene">
                        <div class="ts-v2-scene-body">
                            <h3>Device Return</h3>
                            <p>Lost electronics can be returned faster using direct but anonymized communication.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="ts-v2-compare">
            <div class="ts-container">
                <div class="ts-v2-head ts-reveal">
                    <h2>Direct Sharing vs TagSafe Routing</h2>
                    <p>See why privacy-first contact flow is safer for both finder and owner.</p>
                </div>
                <div class="ts-v2-compare-grid">
                    <article class="ts-v2-compare-card risk ts-reveal">
                        <h3>Direct Number Sharing</h3>
                        <ul class="ts-v2-compare-list">
                            <li>Personal phone number gets exposed to unknown callers.</li>
                            <li>No control over follow-up contact after issue is resolved.</li>
                            <li>Difficult to track communication attempts for audit.</li>
                        </ul>
                    </article>
                    <article class="ts-v2-compare-card good ts-reveal">
                        <h3>TagSafe Secure Routing</h3>
                        <ul class="ts-v2-compare-list">
                            <li>Owner number stays hidden behind relay endpoints.</li>
                            <li>Controlled contact path for calls and messages.</li>
                            <li>Call and message logs support faster incident resolution.</li>
                        </ul>
                    </article>
                </div>
            </div>
        </section>

        <section class="ts-v2-timeline">
            <div class="ts-container">
                <div class="ts-v2-head ts-reveal">
                    <h2>60-Second Contact Timeline</h2>
                    <p>A typical secure handoff from scan to owner response.</p>
                </div>
                <div class="ts-v2-flow">
                    <article class="ts-v2-flow-card ts-reveal">
                        <span class="time">00s</span>
                        <h4>QR Scan</h4>
                        <p>Finder scans code and reaches the TagSafe contact page.</p>
                    </article>
                    <article class="ts-v2-flow-card ts-reveal">
                        <span class="time">10s</span>
                        <h4>Verification</h4>
                        <p>System validates active service and opens private contact action.</p>
                    </article>
                    <article class="ts-v2-flow-card ts-reveal">
                        <span class="time">25s</span>
                        <h4>Relay Call / SMS</h4>
                        <p>Twilio relay securely links parties without exposing phone numbers.</p>
                    </article>
                    <article class="ts-v2-flow-card ts-reveal">
                        <span class="time">60s</span>
                        <h4>Resolution</h4>
                        <p>Owner receives alert and coordinates quick asset recovery.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="ts-v2-faq">
            <div class="ts-container">
                <div class="ts-v2-head ts-reveal">
                    <h2>Quick Answers</h2>
                    <p>Common questions before activating your first TagSafe.</p>
                </div>
                <div class="ts-v2-faq-grid">
                    <details class="ts-v2-faq-item ts-reveal">
                        <summary>Do I need an app to scan TagSafe QR?</summary>
                        <p>No app is required. Any phone camera can open the secure contact page directly.</p>
                    </details>
                    <details class="ts-v2-faq-item ts-reveal">
                        <summary>Will my personal number be visible to strangers?</summary>
                        <p>No. Calls and messages are routed through masked relay channels for privacy.</p>
                    </details>
                    <details class="ts-v2-faq-item ts-reveal">
                        <summary>Can I disable a QR temporarily?</summary>
                        <p>Yes. You can toggle QR status from dashboard controls whenever needed.</p>
                    </details>
                    <details class="ts-v2-faq-item ts-reveal">
                        <summary>Does this work for multiple asset types?</summary>
                        <p>Yes. You can tag vehicles, bikes, laptops, and other valuables from one account.</p>
                    </details>
                </div>
            </div>
        </section>

        <section class="ts-section" style="padding-top:28px;">
            <div class="ts-container ts-reveal">
                <div class="ts-inline-actions" style="justify-content:center;">
                    <a class="ts-btn ts-btn-primary" href="dashboard.php">Open Dashboard</a>
                    <a class="ts-btn ts-btn-outline" href="pages/marketplace.php">View Pricing Plans</a>
                </div>
            </div>
        </section>
    </main>

    <?php tagsafeRenderFooter(); ?>
    <?php tagsafeMainScript(); ?>
</body>
</html>

