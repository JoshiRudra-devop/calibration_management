<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/schema.php';
requireRole('admin');

$db = getDB();
ensureAdminSchema($db);

$pageTitle  = 'Admin Control Center';
$activePage = 'admin';
include __DIR__ . '/includes/header.php';

$adminId = (int)($_SESSION['user_id'] ?? 0);
$adminIp = getClientIp();
?>

<style>
  .adm-wrap { max-width: 1320px; margin: 1.25rem auto 5rem; padding: 0 1rem; }
  .adm-hero {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;
    background: linear-gradient(135deg, var(--primary), var(--primary-dk)); color: #fff;
    padding: 1.25rem 1.5rem; border-radius: var(--radius-lg); box-shadow: var(--shadow-md); margin-bottom: 1.25rem;
  }
  .adm-hero h1 { margin: 0; font-size: 1.35rem; font-weight: 800; display: flex; align-items: center; gap: 0.6rem; color: #fff; }
  .adm-hero-meta { display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center; font-size: 12px; }
  .adm-pill {
    background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.28);
    padding: 0.3rem 0.7rem; font-weight: 600; color: #fff; display: inline-flex; align-items: center; gap: 0.4rem;
  }
  .adm-tabs {
    display: flex; gap: 0.5rem; flex-wrap: wrap; background: #fff; border: 1.5px solid var(--border);
    padding: 0.55rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-sm);
  }
  .adm-tab {
    border: 1px solid transparent; background: transparent; color: var(--text-mid);
    padding: 0.55rem 0.95rem; font-size: 12.5px; font-weight: 600; cursor: pointer;
    display: inline-flex; align-items: center; gap: 0.45rem; transition: all 0.15s;
  }
  .adm-tab:hover { background: var(--accent-lt); color: var(--primary-dk); }
  .adm-tab.active { background: var(--primary); color: #fff; }
  .adm-panel { display: none; }
  .adm-panel.active { display: block; }
  .adm-card {
    background: #fff; border: 1.5px solid var(--border); border-radius: var(--radius-lg);
    padding: 1.25rem; box-shadow: var(--shadow-sm); margin-bottom: 1.25rem;
  }
  .adm-card-head {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;
    margin-bottom: 1rem; padding-bottom: 0.65rem; border-bottom: 1.5px solid var(--border);
  }
  .adm-card-head h3 { margin: 0; font-size: 1rem; color: var(--primary-dk); display: flex; align-items: center; gap: 0.5rem; }
  .adm-kpis {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 0.85rem; margin-bottom: 1.25rem;
  }
  .adm-kpi {
    background: #fff; border: 1.5px solid var(--border); padding: 1rem 1.1rem; box-shadow: var(--shadow-sm);
  }
  .adm-kpi-val { font-size: 1.55rem; font-weight: 800; color: var(--primary-dk); line-height: 1.1; }
  .adm-kpi-lbl { font-size: 11px; color: var(--text-lt); font-weight: 600; text-transform: uppercase; margin-top: 0.3rem; }
  .adm-filters {
    display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center; margin-bottom: 1rem;
  }
  .adm-input, .adm-select {
    padding: 0.5rem 0.75rem; border: 1.5px solid var(--border); font-size: 12.5px; color: var(--text); background: #fff;
  }
  .adm-btn {
    padding: 0.5rem 0.9rem; border: none; font-size: 12px; font-weight: 600; cursor: pointer;
    display: inline-flex; align-items: center; gap: 0.4rem; text-decoration: none;
  }
  .adm-btn-primary { background: var(--primary); color: #fff; }
  .adm-btn-primary:hover { background: var(--primary-dk); color: #fff; }
  .adm-btn-accent { background: var(--accent); color: #fff; }
  .adm-btn-soft { background: var(--accent-lt); color: var(--primary-dk); border: 1px solid var(--border); }
  .adm-btn-danger { background: #fef2f2; color: var(--danger); border: 1px solid #fecaca; }
  .adm-btn-warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
  .adm-table-wrap { overflow-x: auto; }
  .adm-table { width: 100%; border-collapse: collapse; font-size: 12.5px; text-align: left; }
  .adm-table th {
    background: var(--bg); color: var(--text-mid); font-weight: 700; padding: 0.65rem 0.6rem;
    border-bottom: 2px solid var(--border); white-space: nowrap;
  }
  .adm-table td { padding: 0.6rem; border-bottom: 1px solid #e6f2f0; vertical-align: top; }
  .adm-table tr:hover td { background: #f8fcfb; }
  .badge {
    display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.18rem 0.5rem;
    font-size: 11px; font-weight: 700; white-space: nowrap;
  }
  .b-teal { background: var(--accent-lt); color: var(--primary-dk); }
  .b-green { background: #dcfce7; color: #166534; }
  .b-red { background: #fee2e2; color: #991b1b; }
  .b-amber { background: #fef3c7; color: #92400e; }
  .b-blue { background: #dbeafe; color: #1e40af; }
  .b-gray { background: #f1f5f9; color: #475569; }
  .ip-link {
    background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 0.15rem 0.45rem;
    font-family: ui-monospace, monospace; font-size: 11px; cursor: pointer; font-weight: 600;
  }
  .uid-link {
    background: var(--accent-lt); color: var(--primary-dk); border: 1px solid var(--border); padding: 0.15rem 0.45rem;
    font-weight: 700; font-size: 11px; cursor: pointer;
  }
  .adm-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 1.25rem; }
  .adm-modal-bg {
    display: none; position: fixed; inset: 0; background: rgba(0, 30, 25, 0.55); z-index: 95000;
    align-items: center; justify-content: center; padding: 1rem; backdrop-filter: blur(3px);
  }
  .adm-modal-bg.open { display: flex; }
  .adm-modal {
    background: #fff; border: 1.5px solid var(--border); width: 100%; max-width: 680px; max-height: 90vh;
    overflow-y: auto; padding: 1.5rem; box-shadow: var(--shadow-lg);
  }
  .adm-form-row { margin-bottom: 0.85rem; }
  .adm-form-row label { display: block; font-size: 12px; font-weight: 600; color: var(--text-mid); margin-bottom: 0.3rem; }
  .adm-form-row input, .adm-form-row select {
    width: 100%; padding: 0.6rem 0.75rem; border: 1.5px solid var(--border); font-size: 13px;
  }
  .adm-pager { display: flex; justify-content: space-between; align-items: center; margin-top: 0.85rem; font-size: 12px; color: var(--text-lt); flex-wrap: wrap; gap: 0.5rem; }
</style>

<div class="page-wrapper">
  <div class="adm-wrap">
    <div class="adm-hero">
      <div>
        <h1><i class="fas fa-shield-alt"></i> Admin Control Center</h1>
        <div style="font-size: 12.5px; opacity: 0.9; margin-top: 0.25rem;">
          Activity Logs (IP, Device &amp; Reference Location), Certificate Timestamps, Version Rollback &amp; Compressed Backups
        </div>
      </div>
      <div class="adm-hero-meta">
        <span class="adm-pill"><i class="fas fa-id-badge"></i> Admin ID #<?= $adminId ?></span>
        <span class="adm-pill"><i class="fas fa-network-wired"></i> <?= htmlspecialchars($adminIp) ?></span>
      </div>
    </div>

    <div class="adm-tabs" id="adminTabs">
      <button class="adm-tab active" data-tab="overview"><i class="fas fa-tachometer-alt"></i> Overview &amp; Logins</button>
      <a href="<?= APP_URL ?>/admin_companies.php" class="adm-tab" style="text-decoration:none;"><i class="fas fa-building"></i> Companies</a>
      <button class="adm-tab" data-tab="audit"><i class="fas fa-clipboard-list"></i> Activity Logs</button>
      <button class="adm-tab" data-tab="versions"><i class="fas fa-history"></i> Versions &amp; Rollback</button>
      <button class="adm-tab" data-tab="certificates"><i class="fas fa-certificate"></i> Certificates</button>
      <button class="adm-tab" data-tab="users"><i class="fas fa-users-cog"></i> Users &amp; Devices</button>
      <button class="adm-tab" data-tab="backup"><i class="fas fa-database"></i> Backup &amp; Export</button>
    </div>

    <!-- 1. OVERVIEW -->
    <section class="adm-panel active" id="tab-overview">
      <div class="adm-kpis" id="kpiGrid"></div>

      <div class="adm-card" style="padding: 1rem 1.25rem;">
        <div class="adm-card-head" style="margin-bottom:0.85rem;">
          <h3><i class="fas fa-building"></i> Company Registry Overview</h3>
          <a href="<?= APP_URL ?>/admin_companies.php" class="adm-btn adm-btn-primary"><i class="fas fa-arrow-right"></i> Manage Companies</a>
        </div>
        <div class="adm-kpis" id="companyKpiGrid" style="margin-bottom:0;"></div>
      </div>

      <div class="adm-card">
        <div class="adm-card-head">
          <h3><i class="fas fa-sign-in-alt"></i> Recent Login History (IP, Device &amp; Reference Location)</h3>
          <button class="adm-btn adm-btn-soft" onclick="loadOverview()"><i class="fas fa-sync-alt"></i> Refresh</button>
        </div>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead>
              <tr><th>Time</th><th>User</th><th>Status</th><th>IP Address</th><th>Device</th><th>Reference Location</th></tr>
            </thead>
            <tbody id="recentLoginsBody"></tbody>
          </table>
        </div>
      </div>

      <div class="adm-card">
        <div class="adm-card-head">
          <h3><i class="fas fa-stream"></i> Latest Web App Activities</h3>
          <button class="adm-btn adm-btn-primary" onclick="switchTab('audit')">View All Activity Logs</button>
        </div>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead><tr><th>Time</th><th>User</th><th>IP / Device / Location</th><th>Action</th><th>Summary</th></tr></thead>
            <tbody id="recentLogsBody"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- 2. ACTIVITY LOGS -->
    <section class="adm-panel" id="tab-audit">
      <div class="adm-card">
        <div class="adm-card-head">
          <h3><i class="fas fa-clipboard-list"></i> System-Wide Activity Logs</h3>
          <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <button class="adm-btn adm-btn-soft" onclick="clearAuditFilters()"><i class="fas fa-eraser"></i> Clear</button>
            <button class="adm-btn adm-btn-accent" onclick="exportAuditCsv()"><i class="fas fa-file-csv"></i> Export CSV</button>
          </div>
        </div>
        <div class="adm-filters">
          <input class="adm-input" id="fltUserId" placeholder="User ID" style="width:95px;">
          <input class="adm-input" id="fltIp" placeholder="IP Address" style="width:140px;">
          <select class="adm-select" id="fltAction"><option value="">All Actions</option></select>
          <select class="adm-select" id="fltEntity"><option value="">All Entities</option></select>
          <input class="adm-input" type="date" id="fltFrom" title="From date">
          <input class="adm-input" type="date" id="fltTo" title="To date">
          <input class="adm-input" id="fltQ" placeholder="Search device, location, summary..." style="min-width:200px; flex:1;">
          <button class="adm-btn adm-btn-primary" onclick="loadAuditLogs(1)"><i class="fas fa-search"></i> Filter</button>
        </div>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead>
              <tr><th>#</th><th>Timestamp</th><th>User</th><th>IP Address</th><th>Device</th><th>Reference Location</th><th>Action</th><th>Summary</th><th>Details</th></tr>
            </thead>
            <tbody id="auditLogsBody"></tbody>
          </table>
        </div>
        <div class="adm-pager" id="auditPager"></div>
      </div>
    </section>

    <!-- 3. CERTIFICATE VERSIONS & ROLLBACK -->
    <section class="adm-panel" id="tab-versions">
      <div class="adm-card">
        <div class="adm-card-head">
          <h3><i class="fas fa-history"></i> Deleted &amp; Modified Certificate Versions (Rollback / Restore)</h3>
          <button class="adm-btn adm-btn-soft" onclick="loadVersions(1)"><i class="fas fa-sync-alt"></i> Refresh</button>
        </div>
        <div class="adm-filters">
          <input class="adm-input" id="verCertId" placeholder="Cert ID" style="width:95px;">
          <input class="adm-input" id="verQ" placeholder="Search cert no, company, instrument, user..." style="min-width:220px; flex:1;">
          <select class="adm-select" id="verEvent">
            <option value="">All Version Events</option>
            <option value="before_delete">Deleted Certificates (Before Delete)</option>
            <option value="before_update">Modified Certificates (Before Update)</option>
            <option value="before_rollback">Pre-Rollback Snapshots</option>
          </select>
          <button class="adm-btn adm-btn-primary" onclick="loadVersions(1)"><i class="fas fa-search"></i> Filter</button>
        </div>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead>
              <tr>
                <th>Ver #</th><th>Cert No &amp; Party</th><th>Event</th><th>Current Status</th>
                <th>Changed By (IP / Device / Location)</th><th>Saved At</th><th>Actions</th>
              </tr>
            </thead>
            <tbody id="versionsBody"></tbody>
          </table>
        </div>
        <div class="adm-pager" id="versionsPager"></div>
      </div>
    </section>

    <!-- 4. CERTIFICATES (Admin View with Created & Last Modified Timestamps) -->
    <section class="adm-panel" id="tab-certificates">
      <div class="adm-card">
        <div class="adm-card-head">
          <h3><i class="fas fa-certificate"></i> All Certificates (Admin View with Timestamps)</h3>
          <a href="<?= APP_URL ?>/create_certificate.php" class="adm-btn adm-btn-primary"><i class="fas fa-plus"></i> New Certificate</a>
        </div>
        <div class="adm-filters">
          <input class="adm-input" id="certQ" placeholder="Search cert no, company, site, serial..." style="min-width:240px; flex:1;">
          <select class="adm-select" id="certType"><option value="0">All Instruments</option></select>
          <button class="adm-btn adm-btn-primary" onclick="loadCertificates(1)"><i class="fas fa-search"></i> Filter</button>
        </div>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead>
              <tr><th>Cert No</th><th>Company &amp; Site</th><th>Instrument</th><th>Cal / Due Dates</th><th>Created / Last Modified</th><th>Actions</th></tr>
            </thead>
            <tbody id="certsBody"></tbody>
          </table>
        </div>
        <div class="adm-pager" id="certsPager"></div>
      </div>
    </section>

    <!-- 5. USERS & DEVICES -->
    <section class="adm-panel" id="tab-users">
      <div class="adm-card">
        <div class="adm-card-head">
          <h3><i class="fas fa-users-cog"></i> Users &amp; Last Login Device / Location</h3>
          <button class="adm-btn adm-btn-primary" onclick="openUserModal()"><i class="fas fa-user-plus"></i> Create User</button>
        </div>
        <div class="adm-filters">
          <input class="adm-input" id="usrQ" placeholder="Search ID, name, phone, email..." style="min-width:220px; flex:1;">
          <button class="adm-btn adm-btn-primary" onclick="loadUsers()"><i class="fas fa-search"></i> Search</button>
        </div>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead>
              <tr><th>User ID</th><th>User Info</th><th>Role &amp; Status</th><th>Last Login IP &amp; Time</th><th>Last Login Device &amp; Location</th><th>Actions</th></tr>
            </thead>
            <tbody id="usersBody"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- 6. BACKUP & EXPORT -->
    <section class="adm-panel" id="tab-backup">
      <div class="adm-grid-2">
        <div class="adm-card">
          <div class="adm-card-head">
            <h3><i class="fas fa-file-archive"></i> Compressed Full &amp; Incremental Backups</h3>
          </div>
          <p style="font-size:13px; color:var(--text-mid); line-height:1.55; margin-bottom:1rem;">
            Because PDFs are stored externally on Cloudinary, all certificates, readings, parties, version snapshots, and logs export as a tiny <strong>GZIP-compressed JSON (<code>.json.gz</code>)</strong> archive (typically 80–90% smaller than raw SQL/JSON).
          </p>
          <div style="display:flex; flex-direction:column; gap:0.85rem;">
            <a href="<?= APP_URL ?>/api/admin.php?action=backup_export&mode=full_gz" class="adm-btn adm-btn-primary" style="justify-content:center; padding:0.75rem;">
              <i class="fas fa-download"></i> Download Full Compressed Backup (.json.gz)
            </a>
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap; background:var(--bg); padding:0.75rem; border:1px solid var(--border);">
              <label style="font-size:12px; font-weight:600; color:var(--text-mid);">Incremental Since:</label>
              <input type="date" id="incBackupDate" class="adm-input" value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
              <button type="button" class="adm-btn adm-btn-accent" onclick="downloadIncrementalBackup()">
                <i class="fas fa-compress-arrows-alt"></i> Download Changes (.json.gz)
              </button>
            </div>
            <a href="<?= APP_URL ?>/api/admin.php?action=backup_export&mode=index_csv" class="adm-btn adm-btn-soft" style="justify-content:center; padding:0.7rem;">
              <i class="fas fa-table"></i> Download Searchable Certificate + PDF Link Index (.csv)
            </a>
          </div>
        </div>

        <div class="adm-card">
          <div class="adm-card-head">
            <h3><i class="fas fa-cloud"></i> Recommended Low-Storage Backup Strategy</h3>
          </div>
          <ul style="font-size:13px; color:var(--text-mid); line-height:1.65; padding-left:1.15rem; margin:0;">
            <li><strong>PDF Storage (Cloudinary):</strong> Keep PDFs in Cloudinary (already organized by <code>shreeji_certificates/{Instrument}/{Party}/{Site}/{CertNo}</code>), so you never duplicate bulky PDF binaries in database backups.</li>
            <li><strong>Database Archive (<code>.json.gz</code>):</strong> Download a monthly full <code>.json.gz</code> + weekly incremental <code>.json.gz</code> and save to a dedicated Google Drive / OneDrive / Backblaze B2 folder named <code>YYYY-MM</code>.</li>
            <li><strong>Instant Search (<code>.csv</code> Index):</strong> Keep the latest <code>certificates_index.csv</code> in Google Sheets or Excel — searching any Cert No or Company gives the direct Cloudinary PDF link in seconds.</li>
          </ul>
        </div>
      </div>
    </section>
  </div>
</div>

<!-- MODALS -->
<div class="adm-modal-bg" id="inspectModal">
  <div class="adm-modal">
    <div class="adm-card-head">
      <h3 id="inspectTitle"><i class="fas fa-code"></i> Details</h3>
      <button class="adm-btn adm-btn-soft" onclick="closeModal('inspectModal')">Close</button>
    </div>
    <pre id="inspectContent" style="background:#0f172a; color:#e2e8f0; padding:1rem; font-size:12px; overflow:auto; max-height:65vh; white-space:pre-wrap; word-break:break-word;"></pre>
  </div>
</div>

<div class="adm-modal-bg" id="userModal">
  <div class="adm-modal">
    <div class="adm-card-head">
      <h3 id="userModalTitle">Create User</h3>
      <button class="adm-btn adm-btn-soft" onclick="closeModal('userModal')">Close</button>
    </div>
    <form id="userForm">
      <input type="hidden" id="umId" value="0">
      <div class="adm-form-row"><label>Full Name</label><input id="umName" required></div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem;">
        <div class="adm-form-row"><label>Phone (10 digits)</label><input id="umPhone" pattern="[0-9]{10}" maxlength="10" required></div>
        <div class="adm-form-row"><label>Email (required for OTP login)</label><input type="email" id="umEmail"></div>
      </div>
      <div class="adm-form-row" id="umPassRow"><label>Password (min 8 chars + 1 number)</label><input type="password" id="umPass"></div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem;">
        <div class="adm-form-row">
          <label>Role</label>
          <select id="umRole"><option value="operator">Operator</option><option value="admin">Admin</option></select>
        </div>
        <div class="adm-form-row" style="padding-top:1.4rem; display:flex; gap:1rem; flex-wrap:wrap;">
          <label style="display:inline-flex;align-items:center;gap:6px;"><input type="checkbox" id="umActive" style="width:auto;" checked> Active</label>
          <label style="display:inline-flex;align-items:center;gap:6px;"><input type="checkbox" id="umEmailVerified" style="width:auto;"> Email Verified</label>
        </div>
      </div>
      <button type="submit" class="adm-btn adm-btn-primary" style="width:100%; justify-content:center; padding:0.7rem;">Save User</button>
    </form>
  </div>
</div>

<script>
const ADMIN_API = SHREEJI_CONFIG.apiBase + '/admin.php';
const MY_ADMIN_ID = <?= $adminId ?>;

function esc(val) {
  return String(val ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function apiGet(params) {
  const qs = new URLSearchParams(params).toString();
  const res = await fetch(ADMIN_API + '?' + qs, { headers: { 'Accept': 'application/json' } });
  return res.json();
}

async function apiPost(action, payload) {
  const res = await fetch(ADMIN_API + '?action=' + encodeURIComponent(action), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SHREEJI_CONFIG.csrfToken },
    body: JSON.stringify(Object.assign({}, payload, { csrf_token: SHREEJI_CONFIG.csrfToken }))
  });
  return res.json();
}

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function switchTab(tabName) {
  document.querySelectorAll('.adm-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tabName));
  document.querySelectorAll('.adm-panel').forEach(p => p.classList.toggle('active', p.id === 'tab-' + tabName));
  if (tabName === 'overview') loadOverview();
  if (tabName === 'audit') loadAuditLogs(1);
  if (tabName === 'versions') loadVersions(1);
  if (tabName === 'certificates') loadCertificates(1);
  if (tabName === 'users') loadUsers();
}

document.querySelectorAll('.adm-tab').forEach(btn => {
  btn.addEventListener('click', () => switchTab(btn.dataset.tab));
});

function filterAuditByUser(uid) {
  document.getElementById('fltUserId').value = uid || '';
  switchTab('audit');
}
function filterAuditByIp(ip) {
  document.getElementById('fltIp').value = ip || '';
  switchTab('audit');
}
function viewCertVersions(certId) {
  document.getElementById('verCertId').value = certId || '';
  switchTab('versions');
}

function actionBadge(act) {
  const a = String(act || '');
  let cls = 'b-teal';
  if (a.includes('FAIL') || a.includes('DELETE') || a.includes('BLOCKED')) cls = 'b-red';
  else if (a.includes('LOGIN_SUCCESS') || a.includes('CREATE') || a.includes('RESTORE')) cls = 'b-green';
  else if (a.includes('ROLLBACK') || a.includes('BACKUP')) cls = 'b-amber';
  else if (a.includes('UPDATE')) cls = 'b-blue';
  return '<span class="badge ' + cls + '">' + esc(a) + '</span>';
}

// ── 1. OVERVIEW ─────────────────────────────────────────────
async function loadOverview() {
  const data = await apiGet({ action: 'overview' });
  if (!data.success) return;
  const s = data.stats || {};
  const cs = data.company_stats || {};
  document.getElementById('kpiGrid').innerHTML = [
    { val: s.total_certs, lbl: 'Total Certificates' },
    { val: s.overdue_certs, lbl: 'Overdue Certs', warn: Number(s.overdue_certs) > 0 },
    { val: s.deleted_versions, lbl: 'Deleted Snapshots (Restorable)' },
    { val: s.modified_versions, lbl: 'Modified Snapshots' },
    { val: s.logins_24h, lbl: 'Logins (24h)' },
    { val: s.audit_24h, lbl: 'Activities (24h)' },
    { val: s.unique_ips_24h, lbl: 'Unique IPs (24h)' },
    { val: (s.active_users || 0) + ' / ' + (s.total_users || 0), lbl: 'Active Users' },
  ].map(k =>
    '<div class="adm-kpi">' +
      '<div class="adm-kpi-val" style="' + (k.warn ? 'color:var(--danger);' : '') + '">' + esc(k.val ?? 0) + '</div>' +
      '<div class="adm-kpi-lbl">' + esc(k.lbl) + '</div>' +
    '</div>'
  ).join('');

  const compUrl = SHREEJI_CONFIG.appUrl + '/admin_companies.php';
  document.getElementById('companyKpiGrid').innerHTML = [
    { val: cs.total_companies, lbl: 'Total Registered Companies', href: compUrl + '?filter=all' },
    { val: cs.potential_duplicate_companies, lbl: 'Potential Duplicate Companies', sub: (cs.potential_duplicate_pairs || 0) + ' unresolved pair(s)', warn: Number(cs.potential_duplicate_companies) > 0, href: compUrl + '?tab=duplicates' },
    { val: cs.incomplete_contact, lbl: 'Incomplete Contact Info', href: compUrl + '?filter=incomplete_contact' },
    { val: cs.with_gst, lbl: 'Companies With GST', href: compUrl + '?filter=with_gst' },
    { val: cs.without_gst, lbl: 'Companies Without GST', href: compUrl + '?filter=without_gst' },
  ].map(k =>
    '<a href="' + k.href + '" class="adm-kpi" style="text-decoration:none;display:block;transition:transform 0.15s,border-color 0.15s;" onmouseover="this.style.borderColor=\'var(--primary)\'" onmouseout="this.style.borderColor=\'var(--border)\'">' +
      '<div class="adm-kpi-val" style="' + (k.warn ? 'color:#b45309;' : '') + '">' + esc(k.val ?? 0) + '</div>' +
      '<div class="adm-kpi-lbl">' + esc(k.lbl) + '</div>' +
      (k.sub ? '<div style="font-size:11px;color:#b45309;margin-top:0.2rem;font-weight:600;">' + esc(k.sub) + '</div>' : '') +
    '</a>'
  ).join('');

  document.getElementById('recentLoginsBody').innerHTML = (data.recent_logins || []).map(l =>
    '<tr>' +
      '<td style="white-space:nowrap;">' + esc(l.created_at) + '</td>' +
      '<td>' + (l.user_id ? '<button class="uid-link" onclick="filterAuditByUser(' + Number(l.user_id) + ')">#' + esc(l.user_id) + '</button> ' + esc(l.user_label || '') : esc(l.summary || 'Guest')) + '</td>' +
      '<td>' + actionBadge(l.action) + '</td>' +
      '<td><button class="ip-link" onclick="filterAuditByIp(\'' + esc(l.ip_address) + '\')">' + esc(l.ip_address) + '</button></td>' +
      '<td>' + esc(l.device_info || '-') + '</td>' +
      '<td>' + esc(l.location_ref || '-') + '</td>' +
    '</tr>'
  ).join('') || '<tr><td colspan="6">No login activity recorded yet.</td></tr>';

  document.getElementById('recentLogsBody').innerHTML = (data.recent_logs || []).map(l =>
    '<tr>' +
      '<td style="white-space:nowrap;">' + esc(l.created_at) + '</td>' +
      '<td>' + (l.user_id ? '<button class="uid-link" onclick="filterAuditByUser(' + Number(l.user_id) + ')">#' + esc(l.user_id) + '</button> ' + esc(l.user_label || '') : '<span class="badge b-gray">Guest</span>') + '</td>' +
      '<td><button class="ip-link" onclick="filterAuditByIp(\'' + esc(l.ip_address) + '\')">' + esc(l.ip_address) + '</button><div style="font-size:11px;color:var(--text-mid);margin-top:2px;">' + esc(l.device_info || '-') + '</div><div style="font-size:11px;color:var(--text-lt);">' + esc(l.location_ref || '-') + '</div></td>' +
      '<td>' + actionBadge(l.action) + '</td>' +
      '<td>' + esc(l.summary || '') + '</td>' +
    '</tr>'
  ).join('') || '<tr><td colspan="5">No activities recorded yet.</td></tr>';
}

// ── 2. ACTIVITY LOGS ────────────────────────────────────────
let _auditCache = {};
async function loadAuditLogs(page = 1) {
  const params = {
    action: 'audit_logs',
    page,
    user_id: document.getElementById('fltUserId').value.trim(),
    ip: document.getElementById('fltIp').value.trim(),
    action_filter: document.getElementById('fltAction').value,
    entity_type: document.getElementById('fltEntity').value,
    date_from: document.getElementById('fltFrom').value,
    date_to: document.getElementById('fltTo').value,
    q: document.getElementById('fltQ').value.trim(),
  };
  const data = await apiGet(params);
  if (!data.success) return;

  const actSel = document.getElementById('fltAction');
  if (actSel.options.length <= 1 && Array.isArray(data.actions)) {
    data.actions.forEach(a => actSel.add(new Option(a, a)));
    if (params.action_filter) actSel.value = params.action_filter;
  }
  const entSel = document.getElementById('fltEntity');
  if (entSel.options.length <= 1 && Array.isArray(data.entity_types)) {
    data.entity_types.forEach(e => entSel.add(new Option(e, e)));
    if (params.entity_type) entSel.value = params.entity_type;
  }

  _auditCache = {};
  document.getElementById('auditLogsBody').innerHTML = (data.logs || []).map(l => {
    _auditCache[l.id] = l;
    return '<tr>' +
      '<td>' + esc(l.id) + '</td>' +
      '<td style="white-space:nowrap;">' + esc(l.created_at) + '</td>' +
      '<td>' + (l.user_id ? '<button class="uid-link" onclick="filterAuditByUser(' + Number(l.user_id) + ')">#' + esc(l.user_id) + '</button>' : '<span class="badge b-gray">Guest</span>') + '<div style="font-size:11px;color:var(--text-lt);">' + esc(l.user_label || '') + '</div></td>' +
      '<td><button class="ip-link" onclick="filterAuditByIp(\'' + esc(l.ip_address) + '\')">' + esc(l.ip_address) + '</button></td>' +
      '<td>' + esc(l.device_info || '-') + '</td>' +
      '<td>' + esc(l.location_ref || '-') + '</td>' +
      '<td>' + actionBadge(l.action) + '</td>' +
      '<td>' + esc(l.summary || '') + '</td>' +
      '<td><button class="adm-btn adm-btn-soft" onclick="inspectAudit(' + Number(l.id) + ')"><i class="fas fa-eye"></i></button></td>' +
    '</tr>';
  }).join('') || '<tr><td colspan="9">No matching logs found.</td></tr>';

  renderPager('auditPager', data.total, data.page, data.limit, 'loadAuditLogs');
}

function clearAuditFilters() {
  ['fltUserId','fltIp','fltAction','fltEntity','fltFrom','fltTo','fltQ'].forEach(id => { document.getElementById(id).value = ''; });
  loadAuditLogs(1);
}

function exportAuditCsv() {
  const qs = new URLSearchParams({
    action: 'audit_logs', export: 'csv',
    user_id: document.getElementById('fltUserId').value.trim(),
    ip: document.getElementById('fltIp').value.trim(),
    action_filter: document.getElementById('fltAction').value,
    entity_type: document.getElementById('fltEntity').value,
    date_from: document.getElementById('fltFrom').value,
    date_to: document.getElementById('fltTo').value,
    q: document.getElementById('fltQ').value.trim(),
  });
  window.location.href = ADMIN_API + '?' + qs.toString();
}

function inspectAudit(id) {
  const row = _auditCache[id];
  if (!row) return;
  let parsed = row.details;
  try { parsed = row.details ? JSON.parse(row.details) : null; } catch (e) {}
  document.getElementById('inspectTitle').innerHTML = '<i class="fas fa-code"></i> Activity Log #' + Number(id);
  document.getElementById('inspectContent').textContent = JSON.stringify(Object.assign({}, row, { details: parsed }), null, 2);
  openModal('inspectModal');
}

// ── 3. CERTIFICATE VERSIONS & ROLLBACK ──────────────────────
let _versionsCache = {};
async function loadVersions(page = 1) {
  const data = await apiGet({
    action: 'versions',
    page,
    certificate_id: document.getElementById('verCertId').value.trim(),
    q: document.getElementById('verQ').value.trim(),
    event_type: document.getElementById('verEvent').value,
  });
  if (!data.success) return;

  _versionsCache = {};
  document.getElementById('versionsBody').innerHTML = (data.versions || []).map(v => {
    _versionsCache[v.id] = v;
    const exists = Number(v.exists_by_id) > 0 || Number(v.exists_by_no) > 0;
    let evBadge = '<span class="badge b-blue">Before Update</span>';
    if (v.event_type === 'before_delete') evBadge = '<span class="badge b-red">Before Delete</span>';
    if (v.event_type === 'before_rollback') evBadge = '<span class="badge b-amber">Before Rollback</span>';

    const statusHtml = exists
      ? '<span class="badge b-teal">Exists (Rollbackable)</span>'
      : '<span class="badge b-red">Deleted (Restorable)</span>';

    const btnLabel = exists ? 'Rollback to This' : 'Restore Deleted';
    return '<tr>' +
      '<td><strong>#' + esc(v.id) + '</strong><div style="font-size:11px;color:var(--text-lt);">Cert ID #' + esc(v.certificate_id) + '</div></td>' +
      '<td><strong>' + esc(v.cert_number) + '</strong><div style="font-size:11.5px;">' + esc(v.party_name || '-') + '</div><div style="font-size:11px;color:var(--text-lt);">' + esc(v.instrument_label || '') + '</div></td>' +
      '<td>' + evBadge + '</td>' +
      '<td>' + statusHtml + '</td>' +
      '<td><div>' + esc(v.changed_by_label || 'System') + '</div><div style="font-size:11px;">' + esc(v.ip_address) + ' &bull; ' + esc(v.device_info || '-') + '</div><div style="font-size:11px;color:var(--text-lt);">' + esc(v.location_ref || '-') + '</div></td>' +
      '<td style="white-space:nowrap;">' + esc(v.created_at) + '</td>' +
      '<td style="white-space:nowrap;">' +
        '<button class="adm-btn adm-btn-soft" onclick="inspectVersion(' + Number(v.id) + ')"><i class="fas fa-eye"></i> View</button> ' +
        '<button class="adm-btn adm-btn-warn" onclick="rollbackVersion(' + Number(v.id) + ', \'' + esc(v.cert_number) + '\', ' + (exists ? 'true' : 'false') + ')"><i class="fas fa-undo"></i> ' + btnLabel + '</button>' +
      '</td>' +
    '</tr>';
  }).join('') || '<tr><td colspan="7">No modified or deleted certificate versions captured yet.</td></tr>';

  renderPager('versionsPager', data.total, data.page, data.limit, 'loadVersions');
}

function inspectVersion(id) {
  const v = _versionsCache[id];
  if (!v) return;
  let snap = v.snapshot_json;
  try { snap = JSON.parse(v.snapshot_json); } catch (e) {}
  document.getElementById('inspectTitle').innerHTML = '<i class="fas fa-history"></i> Version #' + Number(id) + ' — ' + esc(v.cert_number);
  document.getElementById('inspectContent').textContent = JSON.stringify(snap, null, 2);
  openModal('inspectModal');
}

async function rollbackVersion(versionId, certNo, exists) {
  const msg = exists
    ? 'Rollback certificate ' + certNo + ' to version #' + versionId + '? Current data will also be saved as a Pre-Rollback snapshot.'
    : 'Restore deleted certificate ' + certNo + ' from version #' + versionId + '?';
  if (!confirm(msg)) return;
  Loader.show('Restoring certificate version...');
  const res = await apiPost('rollback_version', { version_id: versionId });
  if (res.success) {
    Loader.success(res.message);
    loadVersions(1);
  } else {
    Loader.error(res.message || 'Rollback failed');
  }
}

// ── 4. CERTIFICATES ─────────────────────────────────────────
async function loadCertificates(page = 1) {
  const data = await apiGet({
    action: 'certificates',
    page,
    q: document.getElementById('certQ').value.trim(),
    type_id: document.getElementById('certType').value,
  });
  if (!data.success) return;

  const sel = document.getElementById('certType');
  if (sel.options.length <= 1 && Array.isArray(data.types)) {
    data.types.forEach(t => sel.add(new Option(t.label, t.id)));
  }

  document.getElementById('certsBody').innerHTML = (data.certificates || []).map(c =>
    '<tr>' +
      '<td><strong>' + esc(c.cert_number) + '</strong><div style="font-size:11px;color:var(--text-lt);">ID #' + esc(c.id) + '</div></td>' +
      '<td>' + esc(c.party_name) + '<div style="font-size:11px;color:var(--text-lt);">' + esc(c.site_location || '-') + '</div></td>' +
      '<td>' + esc(c.instrument_label) + '</td>' +
      '<td style="white-space:nowrap;">Cal: ' + esc(c.calibration_date) + '<br>Due: ' + esc(c.next_due_date) + '</td>' +
      '<td style="white-space:nowrap;font-size:11.5px;"><div><strong>Created:</strong> ' + esc(c.created_at || '-') + '</div><div><strong>Modified:</strong> ' + esc(c.updated_at || c.created_at || '-') + '</div></td>' +
      '<td style="white-space:nowrap;">' +
        (c.pdf_url ? '<a class="adm-btn adm-btn-soft" target="_blank" href="' + SHREEJI_CONFIG.apiBase + '/proxy_pdf.php?url=' + encodeURIComponent(c.pdf_url) + '">PDF</a> ' : '') +
        '<a class="adm-btn adm-btn-primary" href="' + SHREEJI_CONFIG.appUrl + '/certificates/' + encodeURIComponent(c.instrument_slug) + '.php?id=' + Number(c.id) + '">Edit</a> ' +
        (Number(c.version_count) > 0 ? '<button class="adm-btn adm-btn-warn" onclick="viewCertVersions(' + Number(c.id) + ')">History (' + Number(c.version_count) + ')</button> ' : '') +
        '<button class="adm-btn adm-btn-danger" onclick="deleteCert(' + Number(c.id) + ', \'' + esc(c.cert_number) + '\')">Del</button>' +
      '</td>' +
    '</tr>'
  ).join('') || '<tr><td colspan="6">No certificates found.</td></tr>';

  renderPager('certsPager', data.total, data.page, data.limit, 'loadCertificates');
}

async function deleteCert(id, certNo) {
  if (!confirm('Delete certificate ' + certNo + '? A full snapshot will be saved in Versions & Rollback.')) return;
  const res = await apiPost('delete_certificate', { id });
  if (res.success) { Loader.success(res.message); loadCertificates(1); }
  else Loader.error(res.message);
}

// ── 5. USERS & DEVICES ──────────────────────────────────────
let _usersCache = {};
async function loadUsers() {
  const data = await apiGet({ action: 'users', q: document.getElementById('usrQ').value.trim() });
  if (!data.success) return;

  _usersCache = {};
  document.getElementById('usersBody').innerHTML = (data.users || []).map(u => {
    _usersCache[u.id] = u;
    const isSelf = Number(u.id) === MY_ADMIN_ID;
    return '<tr>' +
      '<td><button class="uid-link" onclick="filterAuditByUser(' + Number(u.id) + ')">#' + esc(u.id) + '</button>' + (isSelf ? ' <span class="badge b-blue">You</span>' : '') + '<div style="font-size:11px;color:var(--text-lt);">' + esc(u.event_count) + ' logs</div></td>' +
      '<td><strong>' + esc(u.name) + '</strong><div style="font-size:11.5px;">' + esc(u.phone) + '</div><div style="font-size:11px;color:var(--text-lt);">' + esc(u.email || '-') + ' ' + (u.email ? (Number(u.email_verified) === 1 ? '<span class="badge b-green" title="Verified for OTP">Verified</span>' : '<span class="badge b-amber" title="Not verified">Unverified</span>') : '') + '</div></td>' +
      '<td><span class="badge ' + (u.role === 'admin' ? 'b-blue' : 'b-teal') + '">' + esc(u.role.toUpperCase()) + '</span> <span class="badge ' + (Number(u.active) ? 'b-green' : 'b-red') + '">' + (Number(u.active) ? 'Active' : 'Disabled') + '</span></td>' +
      '<td>' + (u.last_login_ip ? '<button class="ip-link" onclick="filterAuditByIp(\'' + esc(u.last_login_ip) + '\')">' + esc(u.last_login_ip) + '</button>' : '-') + '<div style="font-size:11px;color:var(--text-lt);">' + esc(u.last_login_at || '') + '</div></td>' +
      '<td><div>' + esc(u.last_login_device || '-') + '</div><div style="font-size:11px;color:var(--text-lt);">' + esc(u.last_login_location || '-') + '</div></td>' +
      '<td style="white-space:nowrap;">' +
        '<button class="adm-btn adm-btn-soft" onclick="openUserModal(' + Number(u.id) + ')">Edit</button> ' +
        '<button class="adm-btn adm-btn-warn" onclick="resetUserPass(' + Number(u.id) + ')">Reset PW</button> ' +
        (!isSelf ? '<button class="adm-btn adm-btn-danger" onclick="deleteUser(' + Number(u.id) + ')">Del</button>' : '') +
      '</td>' +
    '</tr>';
  }).join('') || '<tr><td colspan="6">No users found.</td></tr>';
}

function openUserModal(id = 0) {
  const u = id ? _usersCache[id] : null;
  document.getElementById('userModalTitle').textContent = u ? ('Edit User #' + u.id) : 'Create User';
  document.getElementById('umId').value = u ? u.id : 0;
  document.getElementById('umName').value = u ? u.name : '';
  document.getElementById('umPhone').value = u ? u.phone : '';
  document.getElementById('umEmail').value = u ? (u.email || '') : '';
  document.getElementById('umRole').value = u ? u.role : 'operator';
  document.getElementById('umActive').checked = u ? Number(u.active) === 1 : true;
  document.getElementById('umEmailVerified').checked = u ? Number(u.email_verified) === 1 : false;
  document.getElementById('umPassRow').style.display = u ? 'none' : 'block';
  document.getElementById('umPass').required = !u;
  openModal('userModal');
}

document.getElementById('userForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = Number(document.getElementById('umId').value);
  const res = await apiPost(id > 0 ? 'update_user' : 'create_user', {
    id,
    name: document.getElementById('umName').value.trim(),
    phone: document.getElementById('umPhone').value.trim(),
    email: document.getElementById('umEmail').value.trim(),
    role: document.getElementById('umRole').value,
    active: document.getElementById('umActive').checked ? 1 : 0,
    email_verified: document.getElementById('umEmailVerified').checked ? 1 : 0,
    password: document.getElementById('umPass').value,
  });
  if (res.success) { closeModal('userModal'); Loader.success(res.message); loadUsers(); }
  else Loader.error(res.message);
});

async function resetUserPass(id) {
  const pw = prompt('Enter new password for User #' + id + ' (min 8 chars + 1 number):');
  if (!pw) return;
  const res = await apiPost('reset_user_password', { id, password: pw });
  res.success ? Loader.success(res.message) : Loader.error(res.message);
}

async function deleteUser(id) {
  if (!confirm('Delete User #' + id + '?')) return;
  const res = await apiPost('delete_user', { id });
  if (res.success) { Loader.success(res.message); loadUsers(); }
  else Loader.error(res.message);
}

// ── 6. BACKUP ───────────────────────────────────────────────
function downloadIncrementalBackup() {
  const since = document.getElementById('incBackupDate').value;
  if (!since) { alert('Select a start date.'); return; }
  window.location.href = ADMIN_API + '?action=backup_export&mode=incremental_gz&since=' + encodeURIComponent(since);
}

function renderPager(elId, total, page, limit, fnName) {
  const el = document.getElementById(elId);
  const pages = Math.max(1, Math.ceil((total || 0) / (limit || 25)));
  el.innerHTML =
    '<span>Showing page ' + page + ' of ' + pages + ' (' + total + ' total)</span>' +
    '<div style="display:flex;gap:0.4rem;">' +
      (page > 1 ? '<button class="adm-btn adm-btn-soft" onclick="' + fnName + '(' + (page - 1) + ')">&larr; Prev</button>' : '') +
      (page < pages ? '<button class="adm-btn adm-btn-soft" onclick="' + fnName + '(' + (page + 1) + ')">Next &rarr;</button>' : '') +
    '</div>';
}

document.addEventListener('DOMContentLoaded', () => {
  const hash = (window.location.hash || '').replace('#', '');
  const validTabs = ['overview', 'audit', 'versions', 'certificates', 'users', 'backup'];
  if (hash && validTabs.includes(hash) && hash !== 'overview') {
    switchTab(hash);
  } else {
    loadOverview();
  }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
