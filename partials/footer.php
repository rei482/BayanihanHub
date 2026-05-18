</main>
<?php $footerBase = isset($basepath) ? $basepath : ((strpos($_SERVER['PHP_SELF'], '/admin/') !== false) ? '../' : ''); ?>
<footer style="background:#0a1628;border-top:1px solid rgba(255,255,255,.08);font-family:'Inter',sans-serif;">
  <div style="max-width:1200px;margin:0 auto;padding:48px 24px 0;">
    <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:40px;padding-bottom:40px;border-bottom:1px solid rgba(255,255,255,.07);align-items:start;">

      <!-- Brand col -->
      <div style="display:flex;flex-direction:column;align-items:flex-start;text-align:left;">
        <div style="font-size:20px;font-weight:800;color:#fff;margin-bottom:12px;">
          Bayanihan<span style="color:#eab308;">Hub</span>
        </div>
        <p style="font-size:13px;color:rgba(255,255,255,.42);line-height:1.75;max-width:280px;margin-bottom:12px;">
          A community-based mutual aid platform rooted in the Filipino spirit of unity. Verified, transparent, and powered by compassion.
        </p>
        <p style="font-size:13px;color:rgba(255,255,255,.35);">📍 Barangay Sta. Lucia, Quezon City</p>
      </div>

      <!-- Quick Links -->
      <div>
        <h4 style="font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.35);margin-bottom:16px;">Quick Links</h4>
        <ul style="list-style:none;display:flex;flex-direction:column;gap:10px;">
          <li><a href="<?= $footerBase ?>index.php"      style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;transition:color .2s;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Home</a></li>
          <li><a href="<?= $footerBase ?>campaigns.php"  style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;transition:color .2s;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Browse Campaigns</a></li>
          <li><a href="<?= $footerBase ?>register.php"   style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;transition:color .2s;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Create Account</a></li>
          <li><a href="<?= $footerBase ?>login.php"      style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;transition:color .2s;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Log In</a></li>
        </ul>
      </div>

      <!-- Categories -->
      <div>
        <h4 style="font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.35);margin-bottom:16px;">Categories</h4>
        <ul style="list-style:none;display:flex;flex-direction:column;gap:10px;">
          <li><a href="<?= $footerBase ?>campaigns.php?category=Education+Support" style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Education Support</a></li>
          <li><a href="<?= $footerBase ?>campaigns.php?category=Fire+Relief"       style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Fire Relief</a></li>
          <li><a href="<?= $footerBase ?>campaigns.php?category=Emergency+Medical" style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Emergency Medical</a></li>
          <li><a href="<?= $footerBase ?>campaigns.php?category=Housing+Support"   style="font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;" onmouseover="this.style.color='#eab308'" onmouseout="this.style.color='rgba(255,255,255,.55)'">Housing Support</a></li>
        </ul>
      </div>

    </div>

    <!-- Bottom bar -->
    <div style="padding:20px 0;text-align:center;font-size:12px;color:rgba(255,255,255,.25);">
      © 2026 BayanihanHub — Barangay Sta. Lucia, Quezon City. Powered by compassion.
    </div>
  </div>
</footer>

<style>
.logout-modal-backdrop{
  position:fixed;
  inset:0;
  background:rgba(0,0,0,.68);
  display:none;
  align-items:center;
  justify-content:center;
  z-index:10001; /* Increased from 9999 to ensure modal appears above all elements, including fixed headers and navs */
  padding:20px
}
.logout-modal-backdrop.show{display:flex;}
.logout-modal{width:min(420px,100%);background:#111c38;border:1px solid rgba(240,180,41,.22);border-radius:22px;box-shadow:0 26px 80px rgba(0,0,0,.65);padding:26px;color:#fff;text-align:center}
.logout-modal h3{font-family:'Playfair Display',serif;font-size:1.5rem;margin-bottom:8px;color:#fff}
.logout-modal p{color:rgba(255,255,255,.68);font-size:.95rem;margin-bottom:22px}
.logout-modal-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
.logout-modal-actions button,.logout-modal-actions a{border-radius:999px;padding:10px 22px;font-weight:700;text-decoration:none;cursor:pointer;font-family:'DM Sans',sans-serif}
.logout-cancel{background:transparent;color:#c8d3ee;border:1px solid rgba(200,211,238,.24)}
.logout-confirm{background:#f0b429;color:#080f1e;border:1px solid #f0b429}
</style>
<div class="logout-modal-backdrop" id="logoutModal" aria-hidden="true">
  <div class="logout-modal" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <h3 id="logoutTitle">Are you sure you want to logout?</h3>
    <p>You can cancel and stay logged in, or continue logging out.</p>
    <div class="logout-modal-actions">
      <button type="button" class="logout-cancel" id="logoutCancel">Cancel</button>
      <a href="<?= $footerBase ?>logout.php" class="logout-confirm" id="logoutConfirm" data-no-confirm="1">Logout</a>
    </div>
  </div>
</div>
<script>
(function(){
  const modal=document.getElementById('logoutModal');
  const cancel=document.getElementById('logoutCancel');
  const confirmLink=document.getElementById('logoutConfirm');
  function openLogout(href){
    if(!modal || !confirmLink){
      if(window.confirm('Are you sure you want to logout?')) window.location.href = href;
      return false;
    }
    confirmLink.href = href;
    modal.classList.add('show');
    modal.setAttribute('aria-hidden','false');
    document.body.style.overflow = 'hidden';
    return false;
  }
  function closeModal(){
    if(!modal) return;
    modal.classList.remove('show');
    modal.setAttribute('aria-hidden','true');
    document.body.style.overflow = '';
  }
  function isLogoutLink(link){
    if(!link) return false;
    const href = link.getAttribute('href');
    return typeof href === 'string' && /(^|\/)logout\.php($|\?|#)/.test(href);
  }
  window.BayanihanLogout = { open: openLogout, close: closeModal };
  document.addEventListener('click', function(e){
    const link = e.target.closest('.js-logout-link, a[href*="logout.php"]');
    if(!link || link.dataset.noConfirm === '1' || !isLogoutLink(link)) return;
    e.preventDefault();
    openLogout(link.href);
  });
  cancel && cancel.addEventListener('click',closeModal);
  modal && modal.addEventListener('click',e=>{ if(e.target===modal) closeModal(); });
  document.addEventListener('keydown',e=>{ if(e.key==='Escape') closeModal(); });
})();
</script>