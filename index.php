<?php
require_once __DIR__ . "/config.php";
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BayanihanHub – Verified Help You Can Trust</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;0,900;1,700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --navy:        #080f1e;
    --navy-mid:    #0d1a35;
    --navy-light:  #152347;
    --navy-card:   #111c38;
    --gold:        #f0b429;
    --gold-light:  #fdd368;
    --gold-pale:   #fff8e1;
    --gold-dim:    rgba(240,180,41,0.15);
    --white:       #ffffff;
    --off-white:   #f2f5fb;
    --gray:        #7a8499;
    --gray-light:  #c8d3ee;
    --green:       #1a6b3a;
    --green-dark:  #0f4526;
    --green-mid:   #2d8a52;
    --red-accent:  #c0392b;
    --radius-sm:   8px;
    --radius-md:   14px;
    --radius-lg:   22px;
    --radius-xl:   32px;
  }

  html { scroll-behavior: smooth; }
  body {
    font-family: 'Outfit', sans-serif;
    background: var(--off-white);
    color: var(--navy);
    line-height: 1.6;
    overflow-x: hidden;
  }

  /* ════════════════════ HEADER ════════════════════ */
  .header {
    position: sticky; top: 0; z-index: 100;
    background: linear-gradient(90deg, #060d1c 0%, #0a1529 60%, #0d1a35 100%);
    border-bottom: 1px solid rgba(240,180,41,0.12);
    box-shadow: 0 4px 32px rgba(0,0,0,0.55), 0 1px 0 rgba(240,180,41,0.08);
    padding: 0 52px;
    height: 72px;
    display: flex; align-items: center; justify-content: space-between;
  }

  /* Logo */
  .logo-wrap {
    display: flex; align-items: center; gap: 14px;
    text-decoration: none;
    flex-shrink: 0;
  }
  .logo-img {
    width: 50px; height: 50px;
    border-radius: 50%;
    object-fit: contain;
    border: none;
    background: transparent;
    flex-shrink: 0;
    transition: opacity 0.2s;
    filter: brightness(1.2) saturate(0.8) drop-shadow(0 0 2px rgba(0,0,0,0.1));
    mix-blend-mode: screen;
  }
  .logo-wrap:hover .logo-img { opacity: 0.95; }
  .logo-text { display: flex; flex-direction: column; line-height: 1.2; }
  .logo-name {
    font-family: 'Playfair Display', serif;
    font-size: 1.22rem; font-weight: 800;
    color: var(--white); letter-spacing: -0.01em;
  }
  .logo-name span { color: var(--gold); }
  .logo-sub {
    font-size: 0.65rem; color: rgba(200,211,238,0.65);
    letter-spacing: 0.08em; text-transform: uppercase; font-weight: 400;
    margin-top: 1px;
  }

  /* Nav */
  nav { display: flex; align-items: center; gap: 4px; }
  .nav-link {
    font-size: 0.87rem; font-weight: 500;
    color: rgba(255,255,255,0.65);
    text-decoration: none; padding: 8px 18px;
    border-radius: 50px;
    transition: color 0.2s, background 0.2s;
    letter-spacing: 0.01em;
  }
  .nav-link:hover { color: #fff; background: rgba(255,255,255,0.08); }
  .nav-link.active { color: var(--gold); background: rgba(240,180,41,0.1); }
  .nav-badge { background: #dc2626; color: white; font-size: 10px; font-weight: 800; padding: 2px 5px; border-radius: 99px; margin-left: -6px; margin-top: -12px; vertical-align: super; }
  .nav-role-badge {
    display: inline-flex; align-items: center;
    padding: 3px 10px; border-radius: 99px;
    font-size: 11px; font-weight: 800; letter-spacing: .3px;
    background: rgba(240,180,41,.12);
    color: var(--gold-light);
    border: 1px solid rgba(240,180,41,.30);
    box-shadow: 0 4px 14px rgba(0,0,0,.25);
  }
  .nav-role-badge.resident { background: #dcfce7; color: #166534; border-color: #86efac; }
  .nav-role-badge.donor { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
  .nav-role-badge.admin { background: #fef3dc; color: #92400e; border-color: var(--gold); }
  .btn-login {
    font-size: 0.87rem; font-weight: 700;
    color: var(--navy);
    background: var(--gold);
    padding: 9px 26px; border-radius: 50px;
    text-decoration: none; border: none; cursor: pointer;
    transition: background 0.2s, transform 0.15s, box-shadow 0.2s;
    letter-spacing: 0.01em;
    box-shadow: 0 2px 16px rgba(240,180,41,0.35);
    margin-left: 8px;
  }
  .btn-login:hover {
    background: var(--gold-light);
    transform: translateY(-1px);
    box-shadow: 0 6px 24px rgba(240,180,41,0.5);
  }

  /* ════════════════════ HERO ════════════════════ */
  .hero {
    position: relative;
    min-height: 91vh;
    display: flex; align-items: center;
    overflow: hidden;
  }
  .hero-bg {
    position: absolute; inset: 0;
    background-image: url('https://images.unsplash.com/photo-1593113598332-cd288d649433?w=1600&auto=format&fit=crop&q=80');
    background-size: cover; background-position: center 40%;
    filter: brightness(0.35) saturate(0.7);
    z-index: 0;
    transform: scale(1.03);
  }
  /* Layered overlays for depth */
  .hero-overlay {
    position: absolute; inset: 0;
    background:
      linear-gradient(105deg, rgba(6,13,28,0.88) 0%, rgba(8,16,30,0.6) 45%, rgba(8,16,30,0.25) 100%),
      linear-gradient(0deg, rgba(6,13,28,0.6) 0%, transparent 50%);
    z-index: 1;
  }
  /* Gold accent line on the left */
  .hero-accent {
    position: absolute; left: 0; top: 10%; bottom: 10%;
    width: 3px;
    background: linear-gradient(to bottom, transparent, var(--gold), transparent);
    z-index: 2;
    opacity: 0.6;
  }
  .hero-inner {
    position: relative; z-index: 3;
    max-width: 1200px; margin: 0 auto;
    padding: 0 72px;
    width: 100%;
  }
  .hero-eyebrow {
    display: inline-flex; align-items: center; gap: 9px;
    background: rgba(240,180,41,0.12);
    border: 1px solid rgba(240,180,41,0.35);
    color: var(--gold-light);
    font-size: 0.78rem; font-weight: 600;
    padding: 7px 18px; border-radius: 50px;
    margin-bottom: 28px; letter-spacing: 0.05em;
    backdrop-filter: blur(8px);
    text-transform: uppercase;
  }
  .hero-text { max-width: 660px; }
  h1 {
    font-family: 'Playfair Display', serif;
    font-size: clamp(2.7rem, 5.5vw, 4.2rem);
    font-weight: 900;
    color: var(--white);
    line-height: 1.08;
    margin-bottom: 24px;
    letter-spacing: -0.025em;
  }
  h1 .highlight {
    color: var(--gold);
    font-style: italic;
    position: relative;
  }
  .hero-sub {
    font-size: 1.06rem; font-weight: 300;
    color: rgba(255,255,255,0.75);
    max-width: 500px;
    line-height: 1.78;
    margin-bottom: 42px;
  }
  /* Trust badges */
  .trust-pills {
    display: flex; flex-wrap: wrap; gap: 10px;
    margin-bottom: 36px;
  }
  .trust-pill {
    display: inline-flex; align-items: center; gap: 6px;
    background: rgba(255,255,255,0.07);
    border: 1px solid rgba(255,255,255,0.12);
    color: rgba(255,255,255,0.7);
    font-size: 0.75rem; font-weight: 500;
    padding: 5px 14px; border-radius: 50px;
    letter-spacing: 0.02em;
    backdrop-filter: blur(4px);
  }
  /* CTA Buttons */
  .hero-btns { display: flex; gap: 14px; flex-wrap: wrap; }
  .btn {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 14px 34px; border-radius: 50px;
    font-size: 0.95rem; font-weight: 700;
    text-decoration: none; cursor: pointer; border: none;
    transition: transform 0.18s, box-shadow 0.18s, background 0.18s;
    letter-spacing: 0.015em;
  }
  .btn:hover { transform: translateY(-2px); }
  .btn-gold {
    background: var(--gold); color: var(--navy);
    box-shadow: 0 4px 24px rgba(240,180,41,0.45);
  }
  .btn-gold:hover {
    background: var(--gold-light);
    box-shadow: 0 10px 36px rgba(240,180,41,0.6);
  }
  .btn-outline {
    background: transparent; color: var(--white);
    border: 2px solid rgba(255,255,255,0.45);
  }
  .btn-outline:hover { background: rgba(255,255,255,0.1); border-color: rgba(255,255,255,0.8); }

  /* Scroll hint */
  .scroll-hint {
    position: absolute; bottom: 32px; left: 50%; transform: translateX(-50%);
    z-index: 3; display: flex; flex-direction: column; align-items: center; gap: 8px;
    color: rgba(255,255,255,0.35); font-size: 0.68rem; letter-spacing: 0.14em; text-transform: uppercase;
  }
  .scroll-line {
    width: 1px; height: 40px;
    background: linear-gradient(to bottom, rgba(240,180,41,0.5), transparent);
    animation: scrollPulse 2s ease-in-out infinite;
  }
  @keyframes scrollPulse {
    0%,100% { opacity:0.4; transform:scaleY(1); }
    50%      { opacity:1;   transform:scaleY(1.12); }
  }

  /* ════════════════════ CATEGORY STRIP ════════════════════ */
  .categories-strip {
    background: var(--white);
    border-bottom: 1px solid rgba(0,0,0,0.06);
    display: grid; grid-template-columns: repeat(4, 1fr);
    box-shadow: 0 4px 20px rgba(0,0,0,0.05);
  }
  .cat-strip-item {
    display: flex; align-items: center; gap: 16px;
    padding: 28px 32px;
    border-right: 1px solid rgba(0,0,0,0.06);
    transition: background 0.2s;
    cursor: default;
  }
  .cat-strip-item:last-child { border-right: none; }
  .cat-strip-item:hover { background: var(--off-white); }
  .cat-strip-icon {
    width: 52px; height: 52px; border-radius: var(--radius-md);
    background: var(--navy-mid); display: flex; align-items: center;
    justify-content: center; font-size: 1.5rem; flex-shrink: 0;
    box-shadow: 0 2px 12px rgba(8,15,30,0.14);
  }
  .cat-strip-text h3 { font-size: 0.9rem; font-weight: 600; color: var(--navy); margin-bottom: 3px; }
  .cat-strip-text p  { font-size: 0.77rem; color: var(--gray); line-height: 1.4; }

  /* ════════════════════ SECTION WRAPPER ════════════════════ */
  .section { max-width: 1200px; margin: 0 auto; padding: 72px 52px; }
  .section-head {
    display: flex; 
    align-items: flex-end; 
    justify-content: space-between;
    margin-bottom: 40px;
    width: 100%;
    box-sizing: border-box;
    gap: 20px;
    flex-wrap: wrap;
  }
  .section-head>div { flex: 1 1 auto; min-width: 0; }
  .section-head>a { flex-shrink: 0; white-space: nowrap; }
  .section-head h2 {
    font-family: 'Playfair Display', serif;
    font-size: 2rem; font-weight: 800; color: var(--navy); margin-bottom: 6px;
    word-break: break-word;
    overflow-wrap: break-word;
    margin: 0 0 6px 0;
  }
  .section-head p { color: var(--gray); font-size: 0.91rem; margin: 0; }
  .btn-ghost {
    color: var(--green-mid); font-size: 0.87rem; font-weight: 600;
    text-decoration: none; padding: 8px 20px; border-radius: 50px;
    border: 1.5px solid var(--green-mid);
    transition: background 0.2s, color 0.2s;
    white-space: nowrap;
  }
  .btn-ghost:hover { background: var(--green-mid); color: #fff; }
  .btn-view-all {
    color: #1e3a8a !important;
    border-color: #1e3a8a !important;
  }
  .btn-view-all:hover {
    background: #1e3a8a !important;
    color: #ffd700 !important;
    border-color: #1e3a8a !important;
  }

  /* ════════════════════ CAMPAIGN CARDS ════════════════════ */
  .grid-3 { display: grid; grid-template-columns: repeat(3,1fr); gap: 24px; }
  .campaign-card {
    background: var(--white);
    border-radius: var(--radius-lg);
    overflow: hidden;
    border: 1px solid rgba(0,0,0,0.07);
    transition: transform 0.22s, box-shadow 0.22s;
    display: flex; flex-direction: column;
  }
  .campaign-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 20px 56px rgba(8,15,30,0.14);
  }
  .campaign-card-placeholder {
    height: 130px; font-size: 3rem;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg, var(--navy-mid), var(--navy-light));
    color: #fff;
  }
  .campaign-card-body { padding: 22px; flex: 1; display: flex; flex-direction: column; gap: 10px; }
  .cat-badge {
    display: inline-block; font-size: 0.71rem; font-weight: 600;
    padding: 4px 12px; border-radius: 50px;
    background: var(--gold-pale); color: #7a5800;
    letter-spacing: 0.02em;
  }
  .campaign-card-body h3 { font-size: 0.98rem; font-weight: 700; color: var(--navy); line-height: 1.4; }
  .requester-row { display: flex; align-items: center; gap: 8px; }
  .requester-avatar {
    width: 28px; height: 28px; border-radius: 50%;
    background: var(--navy-mid); color: var(--gold);
    font-size: 0.7rem; font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
  }
  .text-sm { font-size: 0.81rem; }
  .text-gray { color: var(--gray); }
  .progress-wrap { margin-top: 6px; }
  .progress { height: 7px; background: #eef0f4; border-radius: 10px; overflow: hidden; margin-bottom: 8px; }
  .progress-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--green-mid), var(--gold));
    border-radius: 10px;
    transition: width 0.4s ease;
  }
  .progress-labels { display: flex; justify-content: space-between; font-size: 0.77rem; color: var(--gray); }
  .progress-raised { color: var(--green); font-weight: 600; }
  .btn-primary {
    background: var(--navy); color: var(--white);
    font-size: 0.81rem; font-weight: 600; padding: 9px 18px;
    border-radius: 50px; text-decoration: none;
    transition: background 0.2s, transform 0.15s;
    border: none;
  }
  .btn-primary:hover { background: var(--navy-light); transform: translateY(-1px); }
  .btn-sm-ghost {
    background: transparent; border: 1.5px solid #e0e4ed;
    color: var(--gray); font-size: 0.81rem; font-weight: 500;
    padding: 7px 14px; border-radius: 50px;
    text-decoration: none; transition: border-color 0.2s, color 0.2s;
  }
  .btn-sm-ghost:hover { border-color: var(--navy-light); color: var(--navy); }
  .card-actions { display: flex; gap: 8px; margin-top: auto; padding-top: 6px; }

  /* ════════════════════ HOW IT WORKS ════════════════════ */
  .how-bg {
    background: linear-gradient(135deg, #070e1d 0%, #0d1a35 60%, #0a1629 100%);
    position: relative; overflow: hidden;
  }
  /* Subtle pattern overlay */
  .how-bg::before {
    content: '';
    position: absolute; inset: 0;
    background-image: radial-gradient(rgba(240,180,41,0.04) 1px, transparent 1px);
    background-size: 36px 36px;
    pointer-events: none;
  }
  .how-bg .section { padding: 80px 52px; position: relative; }
  .how-bg h2 {
    color: var(--white); text-align: center;
    font-family: 'Playfair Display', serif;
    font-size: 2.1rem; font-weight: 800; margin-bottom: 52px;
  }
  .how-bg h2 span { color: var(--gold); font-style: italic; }
  .how-steps { display: grid; grid-template-columns: repeat(3,1fr); gap: 28px; }
  .how-step {
    text-align: center; padding: 36px 28px;
    background: rgba(255,255,255,0.04);
    border: 1px solid rgba(255,255,255,0.07);
    border-radius: var(--radius-lg);
    transition: background 0.22s, transform 0.22s;
    position: relative;
  }
  .how-step::before {
    content: attr(data-step);
    position: absolute; top: 20px; right: 22px;
    font-family: 'Playfair Display', serif;
    font-size: 3rem; font-weight: 900;
    color: rgba(240,180,41,0.07); line-height: 1;
  }
  .how-step:hover { background: rgba(255,255,255,0.08); transform: translateY(-4px); }
  .how-icon {
    width: 70px; height: 70px; border-radius: 50%;
    background: rgba(240,180,41,0.12);
    border: 2px solid rgba(240,180,41,0.35);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.85rem; margin: 0 auto 22px;
  }
  .how-step h3 { font-size: 1rem; font-weight: 700; color: var(--gold); margin-bottom: 11px; }
  .how-step p  { font-size: 0.87rem; color: rgba(255,255,255,0.6); line-height: 1.75; }

  /* ════════════════════ FOOTER ════════════════════ */
  footer {
    background: var(--navy);
    padding: 36px 52px;
    text-align: center;
    color: rgba(255,255,255,0.35);
    font-size: 0.81rem;
    border-top: 1px solid rgba(255,255,255,0.05);
  }
  footer span { color: var(--gold); }

  /* ════════════════════ RESPONSIVE ════════════════════ */
  @media (max-width: 1024px) {
    .header { padding: 0 32px; }
    .hero-inner { padding: 0 40px; }
    .section { padding-left: 32px; padding-right: 32px; }
  }
  @media (max-width: 900px) {
    .header { padding: 0 24px; }
    .hero-inner { padding: 0 28px; }
    .grid-3, .how-steps { grid-template-columns: 1fr 1fr; }
    .categories-strip { grid-template-columns: 1fr 1fr; }
    .section { padding: 52px 24px; }
    .how-bg .section { padding: 60px 24px; }
  }
  @media (max-width: 600px) {
    .header { padding: 0 18px; height: 64px; }
    .logo-sub { display: none; }
    .logo-img { width: 42px; height: 42px; }
    .grid-3, .how-steps, .categories-strip { grid-template-columns: 1fr; }
    .hero-inner { padding: 0 22px; }
    .section-head { 
      flex-direction: row; 
      flex-wrap: wrap;
      align-items: flex-start; 
      gap: 8px;
      width: 100%;
      box-sizing: border-box;
    }
    .section-head > div { flex: 1 1 auto; min-width: 0; }
    .section-head > a { flex-shrink: 0; white-space: nowrap; }
    .section-head h2 { font-size: 1.3rem; margin: 0 0 4px 0; }
    .section-head p { font-size: 0.8rem; margin: 2px 0 0 0; }
    h1 { font-size: 2.3rem; }
    footer { padding: 28px 20px; }
    .trust-pills { gap: 8px; }
    .hero-btns .btn { padding: 13px 26px; font-size: 0.9rem; }
  }

  .logout-modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.68);display:none;align-items:center;justify-content:center;z-index:9999;padding:20px;}
  .logout-modal-backdrop.show{display:flex;}
  .logout-modal{width:min(420px,100%);background:#111c38;border:1px solid rgba(240,180,41,.22);border-radius:22px;box-shadow:0 26px 80px rgba(0,0,0,.65);padding:26px;color:#fff;text-align:center;}
  .logout-modal h3{font-family:'Playfair Display',serif;font-size:1.5rem;margin-bottom:8px;color:#fff;}
  .logout-modal p{color:rgba(255,255,255,.68);font-size:.95rem;margin-bottom:22px;}
  .logout-modal-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;}
  .logout-modal-actions button,.logout-modal-actions a{border:none;border-radius:999px;padding:10px 22px;font-weight:700;text-decoration:none;cursor:pointer;font-family:'Outfit',sans-serif;}
  .logout-cancel{background:transparent;color:#c8d3ee;border:1px solid rgba(200,211,238,.24)!important;}
  .logout-confirm{background:var(--gold);color:var(--navy);}

</style>
</head>
<body>

<?php require_once __DIR__ . "/partials/navbar.php"; ?>

<!-- ═══════════════════════ HERO ═══════════════════════ -->
<section class="hero">
  <div class="hero-bg"></div>
  <div class="hero-overlay"></div>
  <div class="hero-accent"></div>
  <div class="hero-inner">
    <div class="hero-text">
      <div class="hero-eyebrow">🤝 Barangay Sta. Lucia · Quezon City</div>
      <h1>Verified help you<br>can <span class="highlight">trust.</span></h1>
      <p class="hero-sub">BayanihanHub connects verified Sta. Lucia community members who need help with those who want to give — with full transparency, real identity checks, and zero middlemen.</p>
      <div class="trust-pills">
        <span class="trust-pill">🔐 ID-Verified Members</span>
        <span class="trust-pill">🛡️ Admin-Reviewed Campaigns</span>
        <span class="trust-pill">💯 Zero Hidden Fees</span>
      </div>
      <div class="hero-btns">
        <a class="btn btn-gold" href="campaigns.php">Browse Campaigns</a>
        <?php if (!is_logged_in()): ?>
        <a class="btn btn-outline" href="register.php">Join Free →</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="scroll-hint">
    <span>Scroll</span>
    <div class="scroll-line"></div>
  </div>
</section>

<!-- ═══════════════════════ CATEGORY STRIP ═══════════════════════ -->
<div class="categories-strip">
  <div class="cat-strip-item">
    <div class="cat-strip-icon">🏠</div>
    <div class="cat-strip-text">
      <h3>Emergency Relief</h3>
      <p>Fire victims, disaster survivors, urgent needs</p>
    </div>
  </div>
  <div class="cat-strip-item">
    <div class="cat-strip-icon">🏥</div>
    <div class="cat-strip-text">
      <h3>Medical Assistance</h3>
      <p>Hospital bills, medicines, treatments</p>
    </div>
  </div>
  <div class="cat-strip-item">
    <div class="cat-strip-icon">🎓</div>
    <div class="cat-strip-text">
      <h3>Education Support</h3>
      <p>Tuition, school supplies, learning resources</p>
    </div>
  </div>
  <div class="cat-strip-item">
    <div class="cat-strip-icon">💼</div>
    <div class="cat-strip-text">
      <h3>Livelihood</h3>
      <p>Business capital, tools, skills training</p>
    </div>
  </div>
</div>

<!-- ═══════════════════════ FEATURED CAMPAIGNS ═══════════════════════ -->
<div class="section">
  <div class="section-head">
    <div>
      <h2>Campaigns Needing Help</h2>
      <p>Each campaign is manually reviewed and verified before appearing here.</p>
    </div>
    <a class="btn-ghost btn-view-all" href="campaigns.php">View All →</a>
  </div>

  <?php
  // ── Fetch up to 6 approved campaigns from the database ──────────────
  $idx_catEmoji = [
    'Education Support' => '🎓',
    'Fire Relief'       => '🔥',
    'Homeless Support'  => '🏠',
    'Emergency Medical' => '🏥',
    'Housing Support'   => '🏘️',
    'Livelihood'        => '💼',
  ];
  $idx_catGrad = [
    'Education Support' => 'linear-gradient(135deg,var(--navy-mid),var(--navy-light))',
    'Fire Relief'       => 'linear-gradient(135deg,#3a1a1a,#6b2e2e)',
    'Homeless Support'  => 'linear-gradient(135deg,#1a1a3a,#2e2e6b)',
    'Emergency Medical' => 'linear-gradient(135deg,#0a2a1a,#1b5c38)',
    'Housing Support'   => 'linear-gradient(135deg,#1a2a0a,#3a5c1b)',
    'Livelihood'        => 'linear-gradient(135deg,#2a1a0a,#5c3a1b)',
  ];
  $idx_catBadge = [
    'Education Support' => 'background:var(--gold-pale);color:#7a5800',
    'Fire Relief'       => 'background:#fff3f3;color:#8a2020',
    'Homeless Support'  => 'background:#f3f3ff;color:#20208a',
    'Emergency Medical' => 'background:#edf9f1;color:#1b6c3a',
    'Housing Support'   => 'background:#f1fff3;color:#1b6c3a',
    'Livelihood'        => 'background:#fff8f1;color:#7a3800',
  ];

  $idx_stmt = $pdo->prepare("
    SELECT c.id, c.title, c.category, c.goal_amount, c.raised_amount,
           u.full_name, u.first_name
    FROM campaigns c
    JOIN users u ON u.id = c.user_id
    WHERE c.status = 'Approved'
    ORDER BY c.created_at DESC
    LIMIT 6
  ");
  $idx_stmt->execute();
  $idx_campaigns = $idx_stmt->fetchAll();
  ?>

  <?php if (empty($idx_campaigns)): ?>
    <div style="text-align:center;padding:60px 24px;color:var(--gray);">
      <div style="font-size:3rem;margin-bottom:16px;">🫙</div>
      <h3 style="font-size:1.1rem;font-weight:600;color:var(--navy);margin-bottom:8px;">No campaigns yet</h3>
      <p style="font-size:0.9rem;">Be the first to create a campaign and get community support.</p>
      <?php if (is_logged_in() && current_role() === 'resident'): ?>
        <a class="btn btn-gold" href="create_campaign.php" style="display:inline-flex;margin-top:20px;">+ Start a Campaign</a>
      <?php else: ?>
        <a class="btn btn-outline" href="register.php" style="display:inline-flex;margin-top:20px;background:var(--navy);color:#fff;border-color:var(--navy);">Join to Create a Campaign</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
  <div class="grid-3">
    <?php foreach ($idx_campaigns as $ic):
      $ic_pct   = ($ic['goal_amount'] > 0) ? min(100, ($ic['raised_amount'] / $ic['goal_amount']) * 100) : 0;
      $ic_emoji = $idx_catEmoji[$ic['category']] ?? '📋';
      $ic_grad  = $idx_catGrad[$ic['category']]  ?? 'linear-gradient(135deg,var(--navy-mid),var(--navy-light))';
      $ic_badge = $idx_catBadge[$ic['category']] ?? 'background:var(--gold-pale);color:#7a5800';
      $ic_init  = strtoupper(substr($ic['first_name'], 0, 1));
    ?>
    <a href="campaigns.php?view=<?= (int)$ic['id'] ?>" class="campaign-card" style="text-decoration:none;color:inherit;">
      <div class="campaign-card-placeholder" style="background:<?= $ic_grad ?>"><?= $ic_emoji ?></div>
      <div class="campaign-card-body">
        <span class="cat-badge" style="<?= $ic_badge ?>"><?= htmlspecialchars($ic['category']) ?></span>
        <h3><?= htmlspecialchars($ic['title']) ?></h3>
        <div class="requester-row">
          <div class="requester-avatar"><?= $ic_init ?></div>
          <span class="text-sm text-gray"><?= htmlspecialchars($ic['full_name']) ?></span>
        </div>
        <div class="progress-wrap">
          <div class="progress"><div class="progress-fill" style="width:<?= round($ic_pct) ?>%"></div></div>
          <div class="progress-labels">
            <span class="progress-raised">₱<?= number_format((float)$ic['raised_amount'], 0) ?> raised</span>
            <span>Goal: ₱<?= number_format((float)$ic['goal_amount'], 0) ?></span>
          </div>
        </div>
        <div class="card-actions">
          <span class="btn-primary">Donate Now</span>
          <span class="btn-sm-ghost">View →</span>
        </div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- ═══════════════════════ HOW IT WORKS ═══════════════════════ -->
<div class="how-bg">
  <div class="section">
    <h2>How <span>BayanihanHub</span> Works</h2>
    <div class="how-steps">
      <div class="how-step" data-step="01">
        <div class="how-icon">🔐</div>
        <h3>Verified Identity</h3>
        <p>Register with a valid ID and live face capture. Every member is manually verified by the barangay admin.</p>
      </div>
      <div class="how-step" data-step="02">
        <div class="how-icon">📋</div>
        <h3>Submit a Campaign</h3>
        <p>Describe your need with supporting documents. Admin reviews within 24 hours before it goes public.</p>
      </div>
      <div class="how-step" data-step="03">
        <div class="how-icon">💚</div>
        <h3>Community Donates</h3>
        <p>Verified donors fund campaigns directly — full transparency, zero hidden fees, real community impact.</p>
      </div>
    </div>
  </div>
</div>


</main>
<?php require_once __DIR__ . "/partials/footer.php"; ?>

</body>
</html>