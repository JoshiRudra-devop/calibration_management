<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/schema.php';
requireRole('admin');

$db = getDB();
ensureAdminSchema($db);

$pageTitle  = 'Company Management – Admin Panel';
$activePage = 'admin_companies';
include __DIR__ . '/includes/header.php';

$adminId = (int)($_SESSION['user_id'] ?? 0);
$adminIp = getClientIp();
?>

<style>
  .adm-shell { max-width: 1380px; margin: 1.25rem auto 5rem; padding: 0 1rem; display: grid; grid-template-columns: 230px minmax(0, 1fr); gap: 1.25rem; align-items: start; }
  .adm-sidebar {
    background: #fff; border: 1.5px solid var(--border); border-radius: var(--radius-lg);
    padding: 0.9rem; box-shadow: var(--shadow-sm); position: sticky; top: 76px;
  }
  .adm-sidebar-title {
    font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em;
    color: var(--text-lt); padding: 0.35rem 0.65rem 0.55rem; border-bottom: 1px solid var(--border); margin-bottom: 0.5rem;
  }
  .adm-side-link {
    display: flex; align-items: center; gap: 0.55rem; padding: 0.6rem 0.75rem; border-radius: var(--radius);
    font-size: 13px; font-weight: 600; color: var(--text-mid); text-decoration: none; margin-bottom: 0.25rem; transition: all 0.15s;
  }
  .adm-side-link:hover { background: var(--accent-lt); color: var(--primary-dk); }
  .adm-side-link.active { background: var(--primary); color: #fff; }
  .adm-main { min-width: 0; }
  .adm-hero {
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;
    background: linear-gradient(135deg, var(--primary), var(--primary-dk)); color: #fff;
    padding: 1.25rem 1.5rem; border-radius: var(--radius-lg); box-shadow: var(--shadow-md); margin-bottom: 1.25rem;
  }
  .adm-hero h1 { margin: 0; font-size: 1.35rem; font-weight: 800; display: flex; align-items: center; gap: 0.6rem; color: #fff; }
  .adm-hero-sub { font-size: 12.5px; opacity: 0.92; margin-top: 0.25rem; }
  .adm-kpis {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 0.85rem; margin-bottom: 1.25rem;
  }
  .adm-kpi {
    background: #fff; border: 1.5px solid var(--border); border-radius: var(--radius);
    padding: 0.95rem 1.05rem; box-shadow: var(--shadow-sm); cursor: pointer; text-align: left;
    transition: border-color 0.15s, transform 0.15s;
  }
  .adm-kpi:hover { border-color: var(--primary); transform: translateY(-1px); }
  .adm-kpi.active-kpi { border-color: var(--primary); background: #f2fbf9; }
  .adm-kpi-val { font-size: 1.5rem; font-weight: 800; color: var(--primary-dk); line-height: 1.1; }
  .adm-kpi-lbl { font-size: 11px; color: var(--text-lt); font-weight: 700; text-transform: uppercase; margin-top: 0.3rem; }
  .adm-tabs {
    display: flex; gap: 0.5rem; flex-wrap: wrap; background: #fff; border: 1.5px solid var(--border);
    border-radius: var(--radius); padding: 0.5rem; margin-bottom: 1.25rem; box-shadow: var(--shadow-sm);
  }
  .adm-tab {
    border: 1px solid transparent; background: transparent; color: var(--text-mid); border-radius: var(--radius);
    padding: 0.55rem 0.95rem; font-size: 12.5px; font-weight: 700; cursor: pointer;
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
  .adm-filters { display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center; margin-bottom: 1rem; }
  .adm-input, .adm-select {
    padding: 0.55rem 0.75rem; border: 1.5px solid var(--border); border-radius: var(--radius);
    font-size: 13px; color: var(--text); background: #fff;
  }
  .adm-btn {
    padding: 0.5rem 0.9rem; border: none; border-radius: var(--radius); font-size: 12px; font-weight: 700; cursor: pointer;
    display: inline-flex; align-items: center; gap: 0.4rem; text-decoration: none; transition: opacity 0.15s;
  }
  .adm-btn:disabled { opacity: 0.55; cursor: not-allowed; }
  .adm-btn-primary { background: var(--primary); color: #fff; }
  .adm-btn-primary:hover:not(:disabled) { background: var(--primary-dk); color: #fff; }
  .adm-btn-soft { background: var(--accent-lt); color: var(--primary-dk); border: 1px solid var(--border); }
  .adm-btn-warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
  .adm-btn-danger { background: #fef2f2; color: var(--danger); border: 1px solid #fecaca; }
  .adm-table-wrap { overflow-x: auto; }
  .adm-table { width: 100%; border-collapse: collapse; font-size: 12.5px; text-align: left; }
  .adm-table th {
    background: var(--bg); color: var(--text-mid); font-weight: 700; padding: 0.7rem 0.65rem;
    border-bottom: 2px solid var(--border); white-space: nowrap;
  }
  .adm-table th.sortable { cursor: pointer; user-select: none; }
  .adm-table th.sortable:hover { color: var(--primary-dk); }
  .adm-table td { padding: 0.65rem; border-bottom: 1px solid #e6f2f0; vertical-align: middle; }
  .adm-table tr:hover td { background: #f8fcfb; }
  .badge {
    display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.2rem 0.55rem; border-radius: 99px;
    font-size: 11px; font-weight: 700; white-space: nowrap;
  }
  .b-teal { background: var(--accent-lt); color: var(--primary-dk); }
  .b-green { background: #dcfce7; color: #166534; }
  .b-red { background: #fee2e2; color: #991b1b; }
  .b-amber { background: #fef3c7; color: #92400e; }
  .b-blue { background: #dbeafe; color: #1e40af; }
  .b-gray { background: #f1f5f9; color: #475569; }
  .muted-missing { color: var(--text-lt); font-style: italic; font-size: 12px; }
  .adm-pager { display: flex; justify-content: space-between; align-items: center; margin-top: 0.9rem; font-size: 12px; color: var(--text-lt); flex-wrap: wrap; gap: 0.5rem; }
  .dup-card {
    border: 1.5px solid var(--border); border-radius: var(--radius-lg); padding: 1.1rem; margin-bottom: 1rem; background: #fcfefe;
  }
  .dup-card-banner {
    display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem; flex-wrap: wrap;
    background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius); padding: 0.7rem 0.9rem; margin-bottom: 0.9rem;
    font-size: 12.5px; color: #78350f;
  }
  .dup-side-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0.9rem; margin-bottom: 0.9rem; }
  .dup-side-box {
    background: #fff; border: 1px solid var(--border); border-radius: var(--radius); padding: 0.85rem; font-size: 12.5px;
  }
  .dup-side-box h4 { margin: 0 0 0.5rem; font-size: 13.5px; color: var(--primary-dk); }
  .dup-kv { display: flex; justify-content: space-between; gap: 0.5rem; padding: 0.22rem 0; border-bottom: 1px dashed #eef5f4; }
  .dup-kv span:first-child { color: var(--text-lt); font-weight: 600; }
  .dup-conflict-box {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: var(--radius);
    padding: 0.65rem 0.85rem; font-size: 12px; font-weight: 600; margin-bottom: 0.85rem;
  }
  .adm-modal-bg {
    display: none; position: fixed; inset: 0; background: rgba(0, 30, 25, 0.55); z-index: 95000;
    align-items: center; justify-content: center; padding: 1rem; backdrop-filter: blur(3px);
  }
  .adm-modal-bg.open { display: flex; }
  .adm-modal {
    background: #fff; border: 1.5px solid var(--border); border-radius: var(--radius-lg); width: 100%; max-width: 760px; max-height: 92vh;
    overflow-y: auto; padding: 1.4rem; box-shadow: var(--shadow-lg);
  }
  .adm-form-row { margin-bottom: 0.85rem; }
  .adm-form-row label { display: block; font-size: 12px; font-weight: 700; color: var(--text-mid); margin-bottom: 0.3rem; }
  .adm-form-row input, .adm-form-row textarea {
    width: 100%; padding: 0.58rem 0.75rem; border: 1.5px solid var(--border); border-radius: var(--radius); font-size: 13px;
  }
  .adm-err-msg {
    background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 0.6rem 0.8rem; border-radius: var(--radius);
    font-size: 12.5px; font-weight: 600; margin-bottom: 0.85rem; display: none;
  }
  @media (max-width: 960px) {
    .adm-shell { grid-template-columns: 1fr; }
    .adm-sidebar { position: static; display: flex; flex-wrap: wrap; gap: 0.35rem; align-items: center; }
    .adm-sidebar-title { width: 100%; margin-bottom: 0.25rem; }
  }
</style>

<div class="page-wrapper">
  <div class="adm-shell">
    <!-- Admin-Only Sidebar Navigation -->
    <aside class="adm-sidebar" aria-label="Admin Navigation">
      <div class="adm-sidebar-title"><i class="fas fa-shield-alt"></i> Admin Navigation</div>
      <a class="adm-side-link" href="<?= APP_URL ?>/admin.php"><i class="fas fa-tachometer-alt"></i> Overview</a>
      <a class="adm-side-link active" href="<?= APP_URL ?>/admin_companies.php"><i class="fas fa-building"></i> Companies</a>
      <a class="adm-side-link" href="<?= APP_URL ?>/admin.php#audit"><i class="fas fa-clipboard-list"></i> Activity Logs</a>
      <a class="adm-side-link" href="<?= APP_URL ?>/admin.php#versions"><i class="fas fa-history"></i> Versions &amp; Rollback</a>
      <a class="adm-side-link" href="<?= APP_URL ?>/admin.php#certificates"><i class="fas fa-certificate"></i> Certificates</a>
      <a class="adm-side-link" href="<?= APP_URL ?>/admin.php#users"><i class="fas fa-users-cog"></i> Users &amp; Devices</a>
      <a class="adm-side-link" href="<?= APP_URL ?>/admin.php#backup"><i class="fas fa-database"></i> Backup &amp; Export</a>
    </aside>

    <div class="adm-main">
      <div class="adm-hero">
        <div>
          <h1><i class="fas fa-building"></i> Company Management</h1>
          <div class="adm-hero-sub">Manage registered companies, contact &amp; GSTIN metadata, admin-only duplicate detection, and transaction-safe merging</div>
        </div>
        <div style="display:flex; gap:0.6rem; flex-wrap:wrap;">
          <button type="button" class="adm-btn" style="background:#fff; color:var(--primary-dk);" id="btnRunDuplicateScan" onclick="runDuplicateScan()">
            <i class="fas fa-search-plus"></i> Scan for Duplicates
          </button>
          <a href="<?= APP_URL ?>/admin.php" class="adm-btn" style="background:rgba(255,255,255,0.16); color:#fff; border:1px solid rgba(255,255,255,0.3);">
            <i class="fas fa-arrow-left"></i> Admin Control Center
          </a>
        </div>
      </div>

      <!-- Dynamic Company Statistics -->
      <div class="adm-kpis" id="compKpis"></div>

      <!-- Sub-navigation Tabs -->
      <div class="adm-tabs" id="compTabs">
        <button type="button" class="adm-tab active" data-tab="all"><i class="fas fa-list"></i> All Companies</button>
        <button type="button" class="adm-tab" data-tab="duplicates">
          <i class="fas fa-clone"></i> Potential Duplicate Companies
          <span class="badge b-amber" id="dupTabBadge">0</span>
        </button>
        <button type="button" class="adm-tab" data-tab="history"><i class="fas fa-history"></i> Merge &amp; Audit History</button>
      </div>

      <!-- TAB 1: ALL COMPANIES -->
      <section class="adm-panel active" id="panel-all">
        <div class="adm-card">
          <div class="adm-card-head">
            <h3><i class="fas fa-building"></i> Registered Companies Directory</h3>
            <button type="button" class="adm-btn adm-btn-soft" onclick="loadCompanies(1)"><i class="fas fa-sync-alt"></i> Refresh</button>
          </div>
          <div class="adm-filters">
            <input class="adm-input" id="compQ" placeholder="Search name, email, contact number, GSTIN, or ID..." style="min-width:250px; flex:1;">
            <select class="adm-select" id="compFilter">
              <option value="all">Active Companies</option>
              <option value="duplicates">Potential Duplicates Only</option>
              <option value="incomplete_contact">Incomplete Contact Info</option>
              <option value="with_gst">With GST Number</option>
              <option value="without_gst">Without GST Number</option>
              <option value="merged">Merged / Archived Companies</option>
            </select>
            <button type="button" class="adm-btn adm-btn-primary" onclick="loadCompanies(1)"><i class="fas fa-search"></i> Search</button>
            <button type="button" class="adm-btn adm-btn-soft" onclick="resetCompanyFilters()"><i class="fas fa-eraser"></i> Reset</button>
          </div>

          <div id="compStateMsg" style="display:none; padding:1.5rem; text-align:center; color:var(--text-lt);"></div>
          <div class="adm-table-wrap">
            <table class="adm-table">
              <thead>
                <tr>
                  <th>Sr. No.</th>
                  <th class="sortable" onclick="toggleCompSort('name')">Company Name <i class="fas fa-sort"></i></th>
                  <th class="sortable" onclick="toggleCompSort('email')">Email Address <i class="fas fa-sort"></i></th>
                  <th class="sortable" onclick="toggleCompSort('contact_no')">Contact Number <i class="fas fa-sort"></i></th>
                  <th class="sortable" onclick="toggleCompSort('gst_no')">GST Number <i class="fas fa-sort"></i></th>
                  <th class="sortable" onclick="toggleCompSort('cert_count')" style="text-align:center;">Total Certificates <i class="fas fa-sort"></i></th>
                  <th>Duplicate Status</th>
                  <th style="text-align:right;">Actions</th>
                </tr>
              </thead>
              <tbody id="compTableBody"></tbody>
            </table>
          </div>
          <div class="adm-pager" id="compPager"></div>
        </div>
      </section>

      <!-- TAB 2: POTENTIAL DUPLICATES -->
      <section class="adm-panel" id="panel-duplicates">
        <div class="adm-card">
          <div class="adm-card-head">
            <h3><i class="fas fa-clone"></i> Potential Duplicate Companies</h3>
            <div style="display:flex; gap:0.75rem; align-items:center; flex-wrap:wrap;">
              <label style="font-size:12px; font-weight:600; color:var(--text-mid); display:inline-flex; align-items:center; gap:0.35rem; cursor:pointer;">
                <input type="checkbox" id="chkIncludeIgnored" onchange="loadDuplicates(false)"> Show ignored / kept-separate decisions (<span id="suppressedCountSpan">0</span>)
              </label>
              <button type="button" class="adm-btn adm-btn-primary" onclick="runDuplicateScan()"><i class="fas fa-search-plus"></i> Scan for Duplicates</button>
            </div>
          </div>
          <div id="dupContainer"></div>
        </div>
      </section>

      <!-- TAB 3: MERGE & AUDIT HISTORY -->
      <section class="adm-panel" id="panel-history">
        <div class="adm-card">
          <div class="adm-card-head">
            <h3><i class="fas fa-code-branch"></i> Company Merge History</h3>
            <button type="button" class="adm-btn adm-btn-soft" onclick="loadCompanyHistory()"><i class="fas fa-sync-alt"></i> Refresh</button>
          </div>
          <div class="adm-table-wrap">
            <table class="adm-table">
              <thead>
                <tr><th>Merge #</th><th>Merged Duplicate (Archived)</th><th>Retained Target</th><th>Certs Moved</th><th>GST Ack</th><th>Performed By</th><th>Merged At</th></tr>
              </thead>
              <tbody id="mergeHistBody"></tbody>
            </table>
          </div>
        </div>

        <div class="adm-card">
          <div class="adm-card-head">
            <h3><i class="fas fa-clipboard-list"></i> Company Modification &amp; Scan Audit Logs</h3>
          </div>
          <div class="adm-table-wrap">
            <table class="adm-table">
              <thead>
                <tr><th>#</th><th>Timestamp</th><th>User</th><th>Action</th><th>Company ID</th><th>Summary</th><th>Details</th></tr>
              </thead>
              <tbody id="compAuditBody"></tbody>
            </table>
          </div>
        </div>
      </section>
    </div>
  </div>
</div>

<!-- VIEW COMPANY MODAL -->
<div class="adm-modal-bg" id="viewCompanyModal">
  <div class="adm-modal">
    <div class="adm-card-head">
      <h3><i class="fas fa-building"></i> <span id="vcTitle">Company Details</span></h3>
      <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('viewCompanyModal')">Close</button>
    </div>
    <div id="vcBody"></div>
  </div>
</div>

<!-- EDIT COMPANY MODAL -->
<div class="adm-modal-bg" id="editCompanyModal">
  <div class="adm-modal" style="max-width:540px;">
    <div class="adm-card-head">
      <h3><i class="fas fa-edit"></i> Edit Company Details <span id="ecIdBadge" class="badge b-teal"></span></h3>
      <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('editCompanyModal')">Close</button>
    </div>
    <div class="adm-err-msg" id="ecErrorBox"></div>
    <form id="editCompanyForm">
      <input type="hidden" id="ecId">
      <div class="adm-form-row">
        <label for="ecName">Company Name *</label>
        <input id="ecName" maxlength="200" required>
      </div>
      <div class="adm-form-row">
        <label for="ecEmail">Email Address (Optional)</label>
        <input id="ecEmail" type="email" maxlength="254" placeholder="company@example.com">
      </div>
      <div class="adm-form-row">
        <label for="ecContact">Contact Number (Optional)</label>
        <input id="ecContact" maxlength="30" placeholder="+91 98765 43210">
      </div>
      <div class="adm-form-row">
        <label for="ecGst">GST Number (Optional — 15-char GSTIN)</label>
        <input id="ecGst" maxlength="15" style="text-transform:uppercase; font-family:ui-monospace,monospace;" placeholder="24AAACC1206D1ZM" oninput="this.value=this.value.toUpperCase()">
      </div>
      <div class="adm-form-row">
        <label for="ecAddress">Registered / Default Address (Optional)</label>
        <textarea id="ecAddress" rows="2" maxlength="1000" placeholder="Optional default address"></textarea>
      </div>
      <div style="font-size:11.5px; color:var(--text-lt); margin-bottom:0.9rem;">
        <i class="fas fa-shield-alt"></i> Historical calibration certificates preserve their originally printed company name.
      </div>
      <div style="display:flex; justify-content:flex-end; gap:0.6rem;">
        <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('editCompanyModal')">Cancel</button>
        <button type="submit" class="adm-btn adm-btn-primary" id="ecSaveBtn"><i class="fas fa-save"></i> Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- REVIEW & MERGE MODAL -->
<div class="adm-modal-bg" id="mergeCompanyModal">
  <div class="adm-modal" style="max-width:820px;">
    <div class="adm-card-head">
      <h3><i class="fas fa-code-branch"></i> Review &amp; Merge Duplicate Companies</h3>
      <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('mergeCompanyModal')">Close</button>
    </div>
    <div class="adm-err-msg" id="mmErrorBox"></div>

    <!-- Step 1: Side-by-side selection -->
    <div id="mergeStep1">
      <div class="dup-side-grid" id="mergeCompareCards"></div>
      <div class="dup-conflict-box" id="mergeGstWarning" style="display:none;"></div>

      <div style="background:#f8fcfb; border:1.5px solid var(--border); border-radius:var(--radius); padding:1rem; margin-bottom:0.9rem;">
        <h4 style="margin:0 0 0.75rem; font-size:13.5px; color:var(--primary-dk);">Select Primary Record &amp; Final Retained Company Values</h4>
        <div class="adm-form-row" style="display:flex; gap:1rem; flex-wrap:wrap;">
          <label style="display:inline-flex; align-items:center; gap:0.4rem; cursor:pointer;">
            <input type="radio" name="mergeTargetChoice" id="rbKeepA" value="A" style="width:auto;" onchange="onPrimaryChange()"> Retain Company A &amp; Merge B
          </label>
          <label style="display:inline-flex; align-items:center; gap:0.4rem; cursor:pointer;">
            <input type="radio" name="mergeTargetChoice" id="rbKeepB" value="B" style="width:auto;" onchange="onPrimaryChange()"> Retain Company B &amp; Merge A
          </label>
        </div>

        <div class="adm-form-row">
          <label>Final Company Name * <span id="mmNamePick"></span></label>
          <input id="mmFinalName" maxlength="200" required>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem;">
          <div class="adm-form-row">
            <label>Final Email Address <span id="mmEmailPick"></span></label>
            <input id="mmFinalEmail" type="email" maxlength="254">
          </div>
          <div class="adm-form-row">
            <label>Final Contact Number <span id="mmPhonePick"></span></label>
            <input id="mmFinalContact" maxlength="30">
          </div>
        </div>
        <div class="adm-form-row">
          <label>Final GST Number <span id="mmGstPick"></span></label>
          <input id="mmFinalGst" maxlength="15" style="text-transform:uppercase; font-family:ui-monospace,monospace;" oninput="this.value=this.value.toUpperCase()">
        </div>
        <div class="adm-form-row">
          <label>Final Address <span id="mmAddrPick"></span></label>
          <input id="mmFinalAddress" maxlength="1000">
        </div>
        <div id="mmGstAckRow" style="display:none; background:#fef2f2; border:1px solid #fecaca; padding:0.65rem; border-radius:var(--radius); margin-top:0.5rem;">
          <label style="display:flex; align-items:center; gap:0.5rem; margin:0; color:#991b1b; cursor:pointer;">
            <input type="checkbox" id="mmGstAckChk" style="width:auto;"> I have verified the conflicting GST numbers and explicitly acknowledge keeping the selected final GSTIN.
          </label>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:0.6rem;">
        <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('mergeCompanyModal')">Cancel</button>
        <button type="button" class="adm-btn adm-btn-primary" id="btnPreviewMerge" onclick="previewMergeStep()"><i class="fas fa-eye"></i> Preview Merge Impact</button>
      </div>
    </div>

    <!-- Step 2: Merge Preview & Explicit Confirm -->
    <div id="mergeStep2" style="display:none;">
      <div id="mergePreviewBody"></div>
      <div style="display:flex; justify-content:space-between; gap:0.6rem; margin-top:1rem;">
        <button type="button" class="adm-btn adm-btn-soft" onclick="showMergeStep1()"><i class="fas fa-arrow-left"></i> Back to Edit Selection</button>
        <div style="display:flex; gap:0.6rem;">
          <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('mergeCompanyModal')">Cancel</button>
          <button type="button" class="adm-btn adm-btn-danger" id="btnConfirmMerge" onclick="executeMerge()"><i class="fas fa-check-double"></i> Confirm Merge</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- AUDIT DETAILS MODAL -->
<div class="adm-modal-bg" id="inspectAuditModal">
  <div class="adm-modal">
    <div class="adm-card-head">
      <h3><i class="fas fa-code"></i> Audit Record Details</h3>
      <button type="button" class="adm-btn adm-btn-soft" onclick="closeModal('inspectAuditModal')">Close</button>
    </div>
    <pre id="inspectAuditPre" style="background:#0f172a; color:#e2e8f0; padding:1rem; border-radius:var(--radius); font-size:12px; overflow:auto; max-height:60vh; white-space:pre-wrap;"></pre>
  </div>
</div>

<script>
const COMP_API = SHREEJI_CONFIG.apiBase + '/admin_companies.php';
let _compSort = 'name';
let _compDir = 'asc';
let _compPage = 1;
let _compCache = {};
let _dupSuggestions = [];
let _auditCache = {};
let _searchTimer = null;
let _mergeState = null;

function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

function showVal(v) {
  const s = String(v ?? '').trim();
  return s !== '' ? esc(s) : '<span class="muted-missing">Not Provided</span>';
}

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

async function compGet(params) {
  const qs = new URLSearchParams(params).toString();
  const res = await fetch(COMP_API + '?' + qs, { headers: { 'Accept': 'application/json' } });
  return res.json();
}

async function compPost(action, payload) {
  const res = await fetch(COMP_API + '?action=' + encodeURIComponent(action), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SHREEJI_CONFIG.csrfToken },
    body: JSON.stringify(Object.assign({}, payload, { csrf_token: SHREEJI_CONFIG.csrfToken }))
  });
  return res.json();
}

function renderKpis(stats) {
  if (!stats) return;
  const activeFilter = document.getElementById('compFilter').value;
  const activeTab = document.querySelector('#compTabs .adm-tab.active')?.dataset?.tab || 'all';
  document.getElementById('dupTabBadge').textContent = String(stats.potential_duplicate_pairs ?? 0);

  const items = [
    { val: stats.total_companies, lbl: 'Total Registered Companies', tab: 'all', filter: 'all', isAct: activeTab === 'all' && activeFilter === 'all' },
    { val: stats.potential_duplicate_companies, lbl: 'Potential Duplicates', sub: (stats.potential_duplicate_pairs || 0) + ' unresolved pair(s)', warn: Number(stats.potential_duplicate_pairs) > 0, tab: 'duplicates', isAct: activeTab === 'duplicates' },
    { val: stats.incomplete_contact, lbl: 'Incomplete Contact Info', tab: 'all', filter: 'incomplete_contact', isAct: activeTab === 'all' && activeFilter === 'incomplete_contact' },
    { val: stats.with_gst, lbl: 'Companies With GST', tab: 'all', filter: 'with_gst', isAct: activeTab === 'all' && activeFilter === 'with_gst' },
    { val: stats.without_gst, lbl: 'Companies Without GST', tab: 'all', filter: 'without_gst', isAct: activeTab === 'all' && activeFilter === 'without_gst' },
  ];
  document.getElementById('compKpis').innerHTML = items.map(k =>
    '<button type="button" class="adm-kpi ' + (k.isAct ? 'active-kpi' : '') + '" onclick="onKpiClick(\'' + k.tab + '\', \'' + (k.filter || 'all') + '\')">' +
      '<div class="adm-kpi-val" style="' + (k.warn ? 'color:#b45309;' : '') + '">' + esc(k.val ?? 0) + '</div>' +
      '<div class="adm-kpi-lbl">' + esc(k.lbl) + '</div>' +
      (k.sub ? '<div style="font-size:11px;color:#b45309;font-weight:700;margin-top:0.2rem;">' + esc(k.sub) + '</div>' : '') +
    '</button>'
  ).join('');
}

function onKpiClick(tab, filter) {
  if (tab === 'all') {
    document.getElementById('compFilter').value = filter;
  }
  switchCompTab(tab);
}

function switchCompTab(tabName) {
  document.querySelectorAll('#compTabs .adm-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tabName));
  document.querySelectorAll('.adm-panel').forEach(p => p.classList.toggle('active', p.id === 'panel-' + tabName));
  if (tabName === 'all') loadCompanies(1);
  if (tabName === 'duplicates') loadDuplicates(false);
  if (tabName === 'history') loadCompanyHistory();
}

document.querySelectorAll('#compTabs .adm-tab').forEach(btn => {
  btn.addEventListener('click', () => switchCompTab(btn.dataset.tab));
});

function toggleCompSort(col) {
  if (_compSort === col) {
    _compDir = _compDir === 'asc' ? 'desc' : 'asc';
  } else {
    _compSort = col;
    _compDir = col === 'cert_count' ? 'desc' : 'asc';
  }
  loadCompanies(1);
}

function resetCompanyFilters() {
  document.getElementById('compQ').value = '';
  document.getElementById('compFilter').value = 'all';
  _compSort = 'name';
  _compDir = 'asc';
  loadCompanies(1);
}

async function loadCompanies(page = 1) {
  _compPage = page;
  const tbody = document.getElementById('compTableBody');
  const stateMsg = document.getElementById('compStateMsg');
  stateMsg.style.display = 'block';
  stateMsg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading companies...';
  tbody.innerHTML = '';

  try {
    const data = await compGet({
      action: 'list',
      page,
      limit: 20,
      q: document.getElementById('compQ').value.trim(),
      filter: document.getElementById('compFilter').value,
      sort: _compSort,
      dir: _compDir,
    });
    if (!data.success) {
      stateMsg.innerHTML = '<span style="color:var(--danger);">' + esc(data.message || 'Failed to load companies.') + '</span>';
      return;
    }

    renderKpis(data.stats);
    const list = data.companies || [];
    _compCache = {};
    list.forEach(c => { _compCache[c.id] = c; });

    if (list.length === 0) {
      stateMsg.innerHTML = '<i class="fas fa-building" style="font-size:1.5rem;opacity:0.4;"></i><div>No companies matched your current search or filter.</div>';
      document.getElementById('compPager').innerHTML = '';
      return;
    }

    stateMsg.style.display = 'none';
    const startIdx = ((data.page || 1) - 1) * (data.limit || 20);
    tbody.innerHTML = list.map((c, idx) => {
      let dupBadge = '<span class="badge b-green"><i class="fas fa-check-circle"></i> Clear</span>';
      if (Number(c.is_merged) === 1) {
        dupBadge = '<span class="badge b-gray">Merged &rarr; #' + esc(c.merged_into_id) + '</span>';
      } else if (c.is_potential_duplicate) {
        dupBadge = '<span class="badge b-amber"><i class="fas fa-exclamation-triangle"></i> Potential Duplicate</span>';
      }

      const actionsHtml = [
        '<button type="button" class="adm-btn adm-btn-soft" onclick="viewCompany(' + Number(c.id) + ')" title="View Company"><i class="fas fa-eye"></i></button>',
        Number(c.is_merged) === 0
          ? '<button type="button" class="adm-btn adm-btn-primary" onclick="openEditCompanyModal(' + Number(c.id) + ')" title="Edit Company"><i class="fas fa-pen"></i></button>'
          : '',
        (c.is_potential_duplicate && Number(c.is_merged) === 0)
          ? '<button type="button" class="adm-btn adm-btn-warn" onclick="openDuplicateForCompany(' + Number(c.id) + ')" title="Review Potential Duplicate"><i class="fas fa-code-branch"></i> Review</button>'
          : '',
      ].filter(Boolean).join(' ');

      return '<tr>' +
        '<td>' + (startIdx + idx + 1) + '</td>' +
        '<td><strong>' + esc(c.name) + '</strong><div style="font-size:11px;color:var(--text-lt);">ID #' + esc(c.id) + (c.merged_into_name ? ' &bull; Merged into ' + esc(c.merged_into_name) : '') + '</div></td>' +
        '<td>' + showVal(c.email) + '</td>' +
        '<td>' + showVal(c.contact_no || c.phone) + '</td>' +
        '<td>' + (c.gst_no ? '<span style="font-family:ui-monospace,monospace;font-weight:700;">' + esc(c.gst_no) + '</span>' : '<span class="muted-missing">Not Provided</span>') + '</td>' +
        '<td style="text-align:center;"><span class="badge b-teal">' + esc(c.cert_count) + '</span></td>' +
        '<td>' + dupBadge + '</td>' +
        '<td style="text-align:right; white-space:nowrap;">' + actionsHtml + '</td>' +
      '</tr>';
    }).join('');

    const pages = Math.max(1, Math.ceil((data.total || 0) / (data.limit || 20)));
    document.getElementById('compPager').innerHTML =
      '<span>Showing page ' + data.page + ' of ' + pages + ' (' + data.total + ' total)</span>' +
      '<div style="display:flex;gap:0.4rem;">' +
        (data.page > 1 ? '<button type="button" class="adm-btn adm-btn-soft" onclick="loadCompanies(' + (data.page - 1) + ')">&larr; Prev</button>' : '') +
        (data.page < pages ? '<button type="button" class="adm-btn adm-btn-soft" onclick="loadCompanies(' + (data.page + 1) + ')">Next &rarr;</button>' : '') +
      '</div>';
  } catch (err) {
    stateMsg.innerHTML = '<span style="color:var(--danger);">Error loading companies: ' + esc(err.message) + '</span>';
  }
}

async function viewCompany(id) {
  document.getElementById('vcTitle').textContent = 'Company #' + id;
  document.getElementById('vcBody').innerHTML = '<div style="padding:1rem;text-align:center;"><i class="fas fa-spinner fa-spin"></i> Loading details...</div>';
  openModal('viewCompanyModal');

  const data = await compGet({ action: 'detail', id });
  if (!data.success || !data.company) {
    document.getElementById('vcBody').innerHTML = '<div class="adm-err-msg" style="display:block;">' + esc(data.message || 'Not found') + '</div>';
    return;
  }

  const c = data.company;
  const sitesHtml = (data.site_locations || []).length
    ? data.site_locations.map(s => '<span class="badge b-teal" style="margin:2px;">' + esc(s) + '</span>').join(' ')
    : '<span class="muted-missing">No site locations recorded</span>';

  const mergesHtml = (data.merge_history || []).length
    ? data.merge_history.map(m =>
        '<div style="font-size:12px;padding:0.4rem 0;border-bottom:1px solid #eef5f4;">' +
          '<strong>#' + esc(m.source_company_id) + ' ' + esc(m.source_company_name) + '</strong> &rarr; <strong>#' + esc(m.target_company_id) + ' ' + esc(m.target_company_name) + '</strong> ' +
          '(' + esc(m.moved_certificates_count) + ' cert link(s) moved &bull; ' + esc(m.created_at) + ')' +
        '</div>'
      ).join('')
    : '<div class="muted-missing">No merge records for this company.</div>';

  const auditHtml = (data.audit_history || []).length
    ? data.audit_history.map(a =>
        '<div style="font-size:12px;padding:0.4rem 0;border-bottom:1px solid #eef5f4;">' +
          '<span class="badge b-blue">' + esc(a.action) + '</span> ' + esc(a.summary || '') +
          '<div style="font-size:11px;color:var(--text-lt);">' + esc(a.user_label || '') + ' &bull; ' + esc(a.created_at) + '</div>' +
        '</div>'
      ).join('')
    : '<div class="muted-missing">No recorded modifications yet.</div>';

  document.getElementById('vcTitle').textContent = c.name + ' (ID #' + c.id + ')';
  document.getElementById('vcBody').innerHTML =
    (Number(c.is_merged) === 1 ? '<div class="dup-conflict-box">This company was merged into #' + esc(c.merged_into_id) + ' (' + esc(c.merged_into_name || '') + ') on ' + esc(c.merged_at) + '.</div>' : '') +
    '<div class="dup-side-box" style="margin-bottom:0.9rem;">' +
      '<div class="dup-kv"><span>Company ID</span><span>#' + esc(c.id) + '</span></div>' +
      '<div class="dup-kv"><span>Company Name</span><span><strong>' + esc(c.name) + '</strong></span></div>' +
      '<div class="dup-kv"><span>Email Address</span><span>' + showVal(c.email) + '</span></div>' +
      '<div class="dup-kv"><span>Contact Number</span><span>' + showVal(c.contact_no || c.phone) + '</span></div>' +
      '<div class="dup-kv"><span>GST Number</span><span>' + showVal(c.gst_no) + '</span></div>' +
      '<div class="dup-kv"><span>Address</span><span>' + showVal(c.address) + '</span></div>' +
      '<div class="dup-kv"><span>Total Certificates</span><span><a href="' + SHREEJI_CONFIG.appUrl + '/dashboard.php?party_id=' + Number(c.id) + '" style="font-weight:700;color:var(--primary);">' + esc(c.cert_count) + ' certificate(s) &rarr;</a></span></div>' +
      '<div class="dup-kv"><span>Site Locations</span><span>' + sitesHtml + '</span></div>' +
    '</div>' +
    '<h4 style="margin:0.75rem 0 0.35rem;font-size:13px;color:var(--primary-dk);">Merge History</h4>' + mergesHtml +
    '<h4 style="margin:0.85rem 0 0.35rem;font-size:13px;color:var(--primary-dk);">Modification Audit History</h4>' + auditHtml;
}

function openEditCompanyModal(id) {
  const c = _compCache[id];
  if (!c) return;
  document.getElementById('ecErrorBox').style.display = 'none';
  document.getElementById('ecId').value = c.id;
  document.getElementById('ecIdBadge').textContent = 'ID #' + c.id;
  document.getElementById('ecName').value = c.name || '';
  document.getElementById('ecEmail').value = c.email || '';
  document.getElementById('ecContact').value = c.contact_no || c.phone || '';
  document.getElementById('ecGst').value = c.gst_no || '';
  document.getElementById('ecAddress').value = c.address || '';
  openModal('editCompanyModal');
}

document.getElementById('editCompanyForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('ecSaveBtn');
  const errBox = document.getElementById('ecErrorBox');
  errBox.style.display = 'none';
  btn.disabled = true;

  try {
    const res = await compPost('update', {
      id: Number(document.getElementById('ecId').value),
      name: document.getElementById('ecName').value.trim(),
      email: document.getElementById('ecEmail').value.trim(),
      contact_no: document.getElementById('ecContact').value.trim(),
      gst_no: document.getElementById('ecGst').value.trim().toUpperCase(),
      address: document.getElementById('ecAddress').value.trim(),
    });
    if (!res.success) {
      errBox.textContent = res.message || 'Could not update company.';
      errBox.style.display = 'block';
      btn.disabled = false;
      return;
    }
    closeModal('editCompanyModal');
    if (typeof Toast !== 'undefined') Toast.success(res.message);
    await loadCompanies(_compPage);
  } catch (err) {
    errBox.textContent = err.message || 'Network error while saving.';
    errBox.style.display = 'block';
  } finally {
    btn.disabled = false;
  }
});

// ── DUPLICATE SCAN & WORKFLOW ───────────────────────────────
async function runDuplicateScan() {
  switchCompTab('duplicates');
  await loadDuplicates(true);
}

async function openDuplicateForCompany(companyId) {
  switchCompTab('duplicates');
  await loadDuplicates(false, companyId);
}

async function loadDuplicates(isManualScan = false, highlightCompanyId = 0) {
  const container = document.getElementById('dupContainer');
  container.innerHTML = '<div style="padding:1.5rem;text-align:center;color:var(--text-lt);"><i class="fas fa-spinner fa-spin"></i> Scanning active companies for duplicates...</div>';

  const includeIgnored = document.getElementById('chkIncludeIgnored').checked ? 1 : 0;
  try {
    const data = isManualScan
      ? await compPost('scan_duplicates', { include_ignored: includeIgnored })
      : await compGet({ action: 'duplicates', include_ignored: includeIgnored });

    if (!data.success) {
      container.innerHTML = '<div class="adm-err-msg" style="display:block;">' + esc(data.message || 'Duplicate scan failed.') + '</div>';
      return;
    }

    renderKpis(data.stats);
    document.getElementById('suppressedCountSpan').textContent = String(data.suppressed_count || 0);
    _dupSuggestions = data.suggestions || [];

    const visible = highlightCompanyId
      ? _dupSuggestions.filter(s => Number(s.company_a.id) === highlightCompanyId || Number(s.company_b.id) === highlightCompanyId)
      : _dupSuggestions;

    if (visible.length === 0) {
      container.innerHTML = '<div style="padding:2rem;text-align:center;color:var(--text-lt);"><i class="fas fa-check-circle" style="font-size:2rem;color:#16a34a;margin-bottom:0.5rem;"></i><div>No unresolved potential duplicate pairs detected.</div></div>';
      return;
    }

    container.innerHTML = visible.map((s, idx) => {
      const a = s.company_a;
      const b = s.company_b;
      const confCls = s.confidence === 'High' ? 'b-red' : (s.confidence === 'Medium' ? 'b-amber' : 'b-blue');
      const fullIdx = _dupSuggestions.indexOf(s);
      const isSuppressed = Boolean(s.decision_status);

      return '<div class="dup-card">' +
        '<div class="dup-card-banner">' +
          '<div><strong><i class="fas fa-clone"></i> These company records appear to represent the same company. Would you like to review and merge them?</strong>' +
            '<div style="margin-top:0.25rem;"><strong>Reason:</strong> ' + esc(s.reason_text) + '</div>' +
          '</div>' +
          '<div style="display:flex;gap:0.4rem;flex-wrap:wrap;align-items:center;">' +
            '<span class="badge ' + confCls + '">' + esc(s.confidence) + ' Confidence</span>' +
            '<span class="badge b-gray" title="Name comparison heuristic only — verify before merging">Name Comparison: ' + esc(s.similarity_score) + '%</span>' +
            (isSuppressed ? '<span class="badge b-teal">Marked: ' + esc(s.decision_status) + '</span>' : '') +
          '</div>' +
        '</div>' +
        ((s.conflicts || []).length ? '<div class="dup-conflict-box"><i class="fas fa-exclamation-triangle"></i> Conflicting info: ' + esc(s.conflicts.join(' | ')) + '</div>' : '') +
        '<div class="dup-side-grid">' +
          renderDupSideBox('Company A', a) +
          renderDupSideBox('Company B', b) +
        '</div>' +
        '<div style="display:flex;gap:0.5rem;flex-wrap:wrap;justify-content:flex-end;">' +
          '<button type="button" class="adm-btn adm-btn-soft" onclick="viewCompany(' + Number(a.id) + ')"><i class="fas fa-eye"></i> View #' + Number(a.id) + '</button>' +
          '<button type="button" class="adm-btn adm-btn-soft" onclick="viewCompany(' + Number(b.id) + ')"><i class="fas fa-eye"></i> View #' + Number(b.id) + '</button>' +
          (isSuppressed
            ? '<button type="button" class="adm-btn adm-btn-soft" onclick="decideDuplicate(' + fullIdx + ', \'reopen\')"><i class="fas fa-undo"></i> Reopen Review</button>'
            : '<button type="button" class="adm-btn adm-btn-soft" onclick="decideDuplicate(' + fullIdx + ', \'ignored\')"><i class="fas fa-eye-slash"></i> Ignore Suggestion</button>' +
              '<button type="button" class="adm-btn adm-btn-soft" onclick="decideDuplicate(' + fullIdx + ', \'kept_separate\')"><i class="fas fa-unlink"></i> Keep Separate</button>'
          ) +
          '<button type="button" class="adm-btn adm-btn-primary" onclick="openMergeModal(' + fullIdx + ')"><i class="fas fa-code-branch"></i> Review &amp; Merge</button>' +
        '</div>' +
      '</div>';
    }).join('');
  } catch (err) {
    container.innerHTML = '<div class="adm-err-msg" style="display:block;">' + esc(err.message) + '</div>';
  }
}

function renderDupSideBox(label, c) {
  return '<div class="dup-side-box">' +
    '<h4>' + esc(label) + ' — ID #' + esc(c.id) + '</h4>' +
    '<div class="dup-kv"><span>Name</span><span><strong>' + esc(c.name) + '</strong></span></div>' +
    '<div class="dup-kv"><span>Email</span><span>' + showVal(c.email) + '</span></div>' +
    '<div class="dup-kv"><span>Contact</span><span>' + showVal(c.phone) + '</span></div>' +
    '<div class="dup-kv"><span>GSTIN</span><span>' + showVal(c.gst_no) + '</span></div>' +
    '<div class="dup-kv"><span>Certificates</span><span><span class="badge b-teal">' + esc(c.cert_count) + '</span></span></div>' +
  '</div>';
}

async function decideDuplicate(idx, decision) {
  const s = _dupSuggestions[idx];
  if (!s) return;
  const res = await compPost('duplicate_decision', {
    company_a_id: Number(s.company_a.id),
    company_b_id: Number(s.company_b.id),
    decision,
    confidence: s.confidence,
    reason: s.reason_text,
  });
  if (res.success) {
    if (typeof Toast !== 'undefined') Toast.success(res.message);
    await loadDuplicates(false);
  } else {
    alert(res.message || 'Action failed.');
  }
}

// ── MERGE REVIEW & PREVIEW ──────────────────────────────────
function openMergeModal(idx) {
  const s = _dupSuggestions[idx];
  if (!s) return;
  _mergeState = { a: s.company_a, b: s.company_b, hasGstConflict: Boolean(s.has_gst_conflict) };

  document.getElementById('mmErrorBox').style.display = 'none';
  document.getElementById('mergeStep1').style.display = 'block';
  document.getElementById('mergeStep2').style.display = 'none';

  document.getElementById('mergeCompareCards').innerHTML =
    renderDupSideBox('Company A', _mergeState.a) +
    renderDupSideBox('Company B', _mergeState.b);

  const gstWarn = document.getElementById('mergeGstWarning');
  const ackRow = document.getElementById('mmGstAckRow');
  document.getElementById('mmGstAckChk').checked = false;
  if (_mergeState.hasGstConflict) {
    gstWarn.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Conflicting GST Numbers: Company A (' + esc(_mergeState.a.gst_no) + ') vs Company B (' + esc(_mergeState.b.gst_no) + '). Please verify carefully before proceeding.';
    gstWarn.style.display = 'block';
    ackRow.style.display = 'block';
  } else {
    gstWarn.style.display = 'none';
    ackRow.style.display = 'none';
  }

  // Default to keeping the record with more certificates (tie: lower ID)
  if (Number(_mergeState.b.cert_count) > Number(_mergeState.a.cert_count)) {
    document.getElementById('rbKeepB').checked = true;
  } else {
    document.getElementById('rbKeepA').checked = true;
  }

  const pickBtn = (field, inputId, label) => {
    const valA = String(_mergeState.a[field] || '').trim();
    const valB = String(_mergeState.b[field] || '').trim();
    let html = '';
    if (valA) html += ' <button type="button" class="badge b-teal" style="border:none;cursor:pointer;" onclick="setMergeField(\'' + inputId + '\',' + JSON.stringify(valA) + ')">Use A</button>';
    if (valB && valB !== valA) html += ' <button type="button" class="badge b-blue" style="border:none;cursor:pointer;" onclick="setMergeField(\'' + inputId + '\',' + JSON.stringify(valB) + ')">Use B</button>';
    return html;
  };
  document.getElementById('mmNamePick').innerHTML = pickBtn('name', 'mmFinalName');
  document.getElementById('mmEmailPick').innerHTML = pickBtn('email', 'mmFinalEmail');
  document.getElementById('mmPhonePick').innerHTML = pickBtn('phone', 'mmFinalContact');
  document.getElementById('mmGstPick').innerHTML = pickBtn('gst_no', 'mmFinalGst');
  document.getElementById('mmAddrPick').innerHTML = pickBtn('address', 'mmFinalAddress');

  onPrimaryChange();
  openModal('mergeCompanyModal');
}

function setMergeField(inputId, value) {
  document.getElementById(inputId).value = value;
}

function onPrimaryChange() {
  if (!_mergeState) return;
  const keepA = document.getElementById('rbKeepA').checked;
  const primary = keepA ? _mergeState.a : _mergeState.b;
  const secondary = keepA ? _mergeState.b : _mergeState.a;

  // Suggest primary value, filling missing info from secondary automatically
  document.getElementById('mmFinalName').value = primary.name || secondary.name || '';
  document.getElementById('mmFinalEmail').value = primary.email || secondary.email || '';
  document.getElementById('mmFinalContact').value = primary.phone || secondary.phone || '';
  document.getElementById('mmFinalGst').value = (primary.gst_no || secondary.gst_no || '').toUpperCase();
  document.getElementById('mmFinalAddress').value = primary.address || secondary.address || '';
}

function showMergeStep1() {
  document.getElementById('mergeStep1').style.display = 'block';
  document.getElementById('mergeStep2').style.display = 'none';
}

async function previewMergeStep() {
  const errBox = document.getElementById('mmErrorBox');
  errBox.style.display = 'none';

  const keepA = document.getElementById('rbKeepA').checked;
  const target = keepA ? _mergeState.a : _mergeState.b;
  const source = keepA ? _mergeState.b : _mergeState.a;
  const finalName = document.getElementById('mmFinalName').value.trim();

  if (!finalName) {
    errBox.textContent = 'Final Company Name is required.';
    errBox.style.display = 'block';
    return;
  }
  if (_mergeState.hasGstConflict && !document.getElementById('mmGstAckChk').checked) {
    errBox.textContent = 'Please acknowledge the conflicting GST numbers before previewing the merge.';
    errBox.style.display = 'block';
    return;
  }

  const preview = await compPost('merge_preview', { source_id: source.id, target_id: target.id });
  if (!preview.success) {
    errBox.textContent = preview.message || 'Could not preview merge.';
    errBox.style.display = 'block';
    return;
  }

  document.getElementById('mergePreviewBody').innerHTML =
    '<div class="dup-card-banner"><strong>Confirm Merge Impact</strong> &mdash; Please review all changes carefully before executing the transaction.</div>' +
    '<div class="dup-side-grid">' +
      '<div class="dup-side-box"><h4>Retained Company</h4><div><strong>#' + esc(target.id) + '</strong> ' + esc(target.name) + '</div><div style="margin-top:0.4rem;">Existing Certs: <strong>' + esc(target.cert_count) + '</strong></div></div>' +
      '<div class="dup-side-box" style="background:#fef2f2;border-color:#fecaca;"><h4 style="color:#991b1b;">Archived Duplicate (Marked Merged)</h4><div><strong>#' + esc(source.id) + '</strong> ' + esc(source.name) + '</div><div style="margin-top:0.4rem;">Certificate links to move: <strong>' + esc(preview.affected_certificates) + '</strong></div></div>' +
    '</div>' +
    '<div class="dup-side-box" style="margin-bottom:0.85rem;">' +
      '<h4>Final Retained Company Details</h4>' +
      '<div class="dup-kv"><span>Company Name</span><span><strong>' + esc(finalName) + '</strong></span></div>' +
      '<div class="dup-kv"><span>Email Address</span><span>' + showVal(document.getElementById('mmFinalEmail').value.trim()) + '</span></div>' +
      '<div class="dup-kv"><span>Contact Number</span><span>' + showVal(document.getElementById('mmFinalContact').value.trim()) + '</span></div>' +
      '<div class="dup-kv"><span>GST Number</span><span>' + showVal(document.getElementById('mmFinalGst').value.trim().toUpperCase()) + '</span></div>' +
      '<div class="dup-kv"><span>Address</span><span>' + showVal(document.getElementById('mmFinalAddress').value.trim()) + '</span></div>' +
    '</div>' +
    '<div style="background:#dcfce7;border:1px solid #86efac;color:#166534;padding:0.75rem;border-radius:var(--radius);font-size:12.5px;">' +
      '<i class="fas fa-shield-alt"></i> <strong>Historical Preservation Guaranteed:</strong> ' + esc(preview.historical_preservation) +
    '</div>';

  document.getElementById('mergeStep1').style.display = 'none';
  document.getElementById('mergeStep2').style.display = 'block';
}

async function executeMerge() {
  const btn = document.getElementById('btnConfirmMerge');
  const errBox = document.getElementById('mmErrorBox');
  errBox.style.display = 'none';
  btn.disabled = true;

  const keepA = document.getElementById('rbKeepA').checked;
  const target = keepA ? _mergeState.a : _mergeState.b;
  const source = keepA ? _mergeState.b : _mergeState.a;

  try {
    const res = await compPost('merge', {
      source_id: Number(source.id),
      target_id: Number(target.id),
      name: document.getElementById('mmFinalName').value.trim(),
      email: document.getElementById('mmFinalEmail').value.trim(),
      contact_no: document.getElementById('mmFinalContact').value.trim(),
      gst_no: document.getElementById('mmFinalGst').value.trim().toUpperCase(),
      address: document.getElementById('mmFinalAddress').value.trim(),
      gst_conflict_acknowledged: document.getElementById('mmGstAckChk').checked ? 1 : 0,
    });
    if (!res.success) {
      errBox.textContent = res.message || 'Merge failed.';
      errBox.style.display = 'block';
      btn.disabled = false;
      return;
    }
    closeModal('mergeCompanyModal');
    if (typeof Toast !== 'undefined') Toast.success(res.message);
    renderKpis(res.stats);
    await loadDuplicates(false);
    await loadCompanies(1);
  } catch (err) {
    errBox.textContent = err.message || 'Network error during merge.';
    errBox.style.display = 'block';
  } finally {
    btn.disabled = false;
  }
}

async function loadCompanyHistory() {
  const data = await compGet({ action: 'merge_history' });
  if (!data.success) return;

  document.getElementById('mergeHistBody').innerHTML = (data.merges || []).map(m =>
    '<tr>' +
      '<td><strong>#' + esc(m.id) + '</strong></td>' +
      '<td>#' + esc(m.source_company_id) + ' ' + esc(m.source_company_name) + '</td>' +
      '<td><strong>#' + esc(m.target_company_id) + ' ' + esc(m.target_company_name) + '</strong></td>' +
      '<td><span class="badge b-teal">' + esc(m.moved_certificates_count) + '</span></td>' +
      '<td>' + (Number(m.gst_conflict_acknowledged) === 1 ? '<span class="badge b-amber">Acknowledged</span>' : '<span class="muted-missing">None</span>') + '</td>' +
      '<td>' + esc(m.merged_by_label || '-') + '<div style="font-size:11px;color:var(--text-lt);">' + esc(m.ip_address) + '</div></td>' +
      '<td style="white-space:nowrap;">' + esc(m.created_at) + '</td>' +
    '</tr>'
  ).join('') || '<tr><td colspan="7">No company merge operations recorded yet.</td></tr>';

  _auditCache = {};
  document.getElementById('compAuditBody').innerHTML = (data.audits || []).map(a => {
    _auditCache[a.id] = a;
    return '<tr>' +
      '<td>#' + esc(a.id) + '</td>' +
      '<td style="white-space:nowrap;">' + esc(a.created_at) + '</td>' +
      '<td>' + esc(a.user_label || '-') + '</td>' +
      '<td><span class="badge b-blue">' + esc(a.action) + '</span></td>' +
      '<td>' + (a.entity_id ? '#' + esc(a.entity_id) : '-') + '</td>' +
      '<td>' + esc(a.summary || '') + '</td>' +
      '<td><button type="button" class="adm-btn adm-btn-soft" onclick="inspectCompAudit(' + Number(a.id) + ')"><i class="fas fa-eye"></i></button></td>' +
    '</tr>';
  }).join('') || '<tr><td colspan="7">No company audit events recorded yet.</td></tr>';
}

function inspectCompAudit(id) {
  const row = _auditCache[id];
  if (!row) return;
  let parsed = row.details;
  try { parsed = row.details ? JSON.parse(row.details) : null; } catch (e) {}
  document.getElementById('inspectAuditPre').textContent = JSON.stringify(Object.assign({}, row, { details: parsed }), null, 2);
  openModal('inspectAuditModal');
}

document.getElementById('compQ').addEventListener('input', () => {
  clearTimeout(_searchTimer);
  _searchTimer = setTimeout(() => loadCompanies(1), 280);
});
document.getElementById('compFilter').addEventListener('change', () => loadCompanies(1));

document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const tab = params.get('tab') || 'all';
  const filter = params.get('filter');
  if (filter && document.querySelector('#compFilter option[value="' + filter + '"]')) {
    document.getElementById('compFilter').value = filter;
  }
  switchCompTab(tab === 'duplicates' || tab === 'history' ? tab : 'all');
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
