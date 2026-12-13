<?php
// ============================================================
//  TRIAL: Unified Dashboard (index_try.php)
//  Allows filling company details once and dynamically loading instrument forms.
// ============================================================
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/schema.php';
requireLogin();
$pageTitle  = 'New Report â€“ Calibration Management System';
$activePage = 'create_certificate';
include __DIR__ . '/includes/header.php';

// Fetch instrument types from DB for the modal selection
$db = getDB();
ensureInstrumentTypesSeeded($db);
$types = $db->query("SELECT slug, label FROM instrument_types WHERE slug NOT IN ('full_lab', 'try_instrument', 'try') ORDER BY label ASC")->fetchAll();
?>

<!-- Custom CSS for the Trial page to keep main CSS untouched -->
<style>
  .trial-hero {
    background: #e0f2f1 !important;
    color: #004d40 !important;
    padding: 1.5rem 2rem 1.25rem !important;
    text-align: center;
    box-shadow: 0 4px 12px rgba(0, 121, 107, 0.03) !important;
    border: 1.5px solid #b2dfdb !important;
    border-radius: var(--radius-lg);
    margin-bottom: 2rem;
  }
  .trial-hero h2 {
    font-size: 1.3rem !important;
    font-weight: 700 !important;
    margin-bottom: 0.3rem !important;
    color: #00796b !important;
  }
  .trial-hero p {
    color: #00695c !important;
    font-size: 0.85rem !important;
  }
  
  .company-card {
    background: #fff;
    border-radius: var(--radius-lg);
    padding: 2rem;
    box-shadow: 0 4px 20px -2px rgba(0, 121, 107, 0.03);
    border: 1.5px solid var(--border);
    margin-bottom: 2.5rem;
  }
  .company-card h3 {
    color: var(--primary);
    font-size: 1.15rem;
    font-weight: 700;
    margin-bottom: 1.25rem;
    border-bottom: 1.5px solid var(--border);
    padding-bottom: 0.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }
  
  .autocomplete-item:last-child {
    border-bottom: none;
  }
  .autocomplete-item:hover,
  .autocomplete-item--active {
    background: var(--accent-lt);
    color: var(--primary-dk);
  }
  .autocomplete-item .loc-tag {
    font-size: 0.8rem;
    background: #e2e8f0;
    color: var(--text-mid);
    padding: 0.15rem 0.5rem;
    border-radius: 4px;
    font-weight: 500;
  }

  /* Instrument Card Wrapper */
  .instrument-wrapper-card {
    background: #fff;
    border-radius: var(--radius-lg);
    border: 1.5px solid var(--border);
    box-shadow: 0 4px 20px -2px rgba(0, 121, 107, 0.03);
    margin-bottom: 2rem;
    overflow: hidden;
    animation: slideIn 0.3s ease-out;
  }
  .instrument-card-header {
    background: #f5fbfb;
    border-bottom: 1.5px solid var(--border);
    padding: 1rem 2rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .instrument-card-header h3 {
    font-size: 1.05rem;
    color: var(--text);
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin: 0;
  }
  .instrument-actions-group {
    display: flex;
    gap: 0.75rem;
    align-items: center;
  }
  .instrument-action-btn {
    border: none;
    padding: 0.5rem 1rem;
    border-radius: 6px;
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 0.4rem;
    transition: all 0.15s ease;
  }
  .instrument-action-btn:active {
    transform: scale(0.97);
  }
  .btn-preview {
    background: #e2e8f0;
    color: var(--text);
  }
  .btn-preview:hover {
    background: #cbd5e1;
  }
  .btn-save {
    background: var(--primary-dk) !important;
    color: #fff !important;
  }
  .btn-save:hover {
    background: #00332a !important;
  }
  .btn-print {
    background: #ffffff !important;
    color: #00695c !important;
    border: 1px solid #b2dfdb !important;
  }
  .btn-print:hover {
    background: #f0f7f6 !important;
    border-color: #00796b !important;
    color: #004d40 !important;
  }
  
  /* Dropdown Styles */
  .more-actions-dropdown {
    position: relative;
    display: inline-block;
  }
  .btn-more {
    background: #f1f5f9;
    color: var(--text);
    padding: 0.5rem 0.75rem;
  }
  .btn-more:hover {
    background: #e2e8f0;
  }
  .dropdown-menu {
    position: absolute;
    right: 0;
    top: 110%;
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow-md);
    min-width: 180px;
    z-index: 1000;
    display: none;
    flex-direction: column;
    padding: 0.5rem 0;
    animation: slideIn 0.15s ease-out;
  }
  .dropdown-menu.show {
    display: flex;
  }
  .dropdown-item {
    background: none;
    border: none;
    padding: 0.6rem 1.2rem;
    text-align: left;
    font-size: 0.85rem;
    font-weight: 500;
    color: var(--text);
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 0.6rem;
    width: 100%;
    transition: background 0.15s, color 0.15s;
  }
  .dropdown-item:hover {
    background: var(--accent-lt);
    color: var(--primary-dk);
  }
  .dropdown-item.text-danger {
    color: var(--danger);
  }
  .dropdown-item.text-danger:hover {
    background: #fee2e2;
    color: var(--danger);
  }
  .dropdown-divider {
    height: 1px;
    background: var(--border);
    margin: 0.4rem 0;
  }
  
  .remove-instrument-btn {
    background: #fee2e2;
    color: var(--danger);
    border: none;
    padding: 0.5rem 1rem;
    border-radius: 6px;
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 0.4rem;
    transition: background 0.2s, color 0.2s;
  }
  .remove-instrument-btn:hover {
    background: var(--danger);
    color: #fff;
  }
  
  .instrument-iframe {
    width: 100%;
    border: none;
    display: block;
    transition: height 0.2s ease;
  }

  /* Global Actions Bar */
  .global-actions-bar {
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border-top: 1px solid var(--border);
    padding: 1.2rem 2rem;
    box-shadow: 0 -8px 30px rgba(15, 23, 42, 0.08);
    z-index: 5000;
    display: none; /* Show only when activeInstrumentsContainer has cards */
    animation: slideUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
  }
  .global-actions-bar.active {
    display: block;
  }
  .actions-content {
    max-width: 1100px;
    margin: 0 auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 1rem;
  }
  .selected-count {
    font-weight: 700;
    color: var(--primary-dk);
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }
  .selected-count::before {
    content: '';
    display: inline-block;
    width: 8px;
    height: 8px;
    background: var(--accent);
    border-radius: 50%;
    animation: pulse 1.5s infinite;
  }
  .global-buttons {
    display: flex;
    gap: 1rem;
    align-items: center;
  }
  .global-btn {
    border: none;
    padding: 0.8rem 1.5rem;
    border-radius: 8px;
    font-weight: 700;
    font-size: 0.95rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.2s ease;
  }
  .global-btn:active {
    transform: scale(0.97);
  }
  .btn-preview-all {
    background: #e2e8f0;
    color: var(--text);
  }
  .btn-preview-all:hover {
    background: #cbd5e1;
  }
  .btn-print-all {
    background: #f1f5f9;
    color: var(--text);
  }
  .btn-print-all:hover {
    background: #e2e8f0;
  }
  .btn-save-all {
    background: var(--primary-dk) !important;
    color: #fff !important;
    box-shadow: 0 4px 12px rgba(0, 77, 64, 0.25) !important;
  }
  .btn-save-all:hover {
    background: #00332a !important;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(0, 77, 64, 0.35) !important;
  }
  .btn-save-all:active {
    transform: translateY(0);
  }
  
  @keyframes slideUp {
    from { transform: translateY(100%); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
  }
  @keyframes pulse {
    0% { transform: scale(0.9); opacity: 0.5; }
    50% { transform: scale(1.2); opacity: 1; }
    100% { transform: scale(0.9); opacity: 0.5; }
  }

  /* Add Instrument CTA Button */
  .add-instrument-cta {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    width: 100%;
    max-width: 280px;
    margin: 3rem auto;
    padding: 1.1rem;
    background: var(--primary-dk) !important;
    color: #fff !important;
    border: none;
    border-radius: var(--radius);
    font-weight: 700;
    font-size: 1.1rem;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(0, 77, 64, 0.3) !important;
    transition: transform 0.2s, box-shadow 0.2s;
  }
  .add-instrument-cta:hover {
    background: #00332a !important;
    transform: translateY(-2px);
    box-shadow: 0 12px 24px rgba(0, 77, 64, 0.4) !important;
  }
  .add-instrument-cta:active {
    transform: translateY(0);
  }

  /* Selection Modal */
  .instrument-modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
    z-index: 10000;
    display: none;
    place-items: center;
    padding: 1.5rem;
  }
  .instrument-modal-overlay.active {
    display: grid;
  }
  .instrument-modal {
    background: #ffffff;
    border-radius: var(--radius-lg);
    padding: 2.5rem;
    max-width: 900px;
    width: 100%;
    max-height: 85vh;
    overflow-y: auto;
    box-shadow: var(--shadow-lg);
    animation: modalScaleIn 0.25s cubic-bezier(0.175, 0.885, 0.32, 1.275);
  }
  .instrument-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 2px solid var(--border);
    padding-bottom: 1rem;
    margin-bottom: 2rem;
  }
  .instrument-modal-header h3 {
    font-size: 1.35rem;
    color: var(--primary);
    font-weight: 800;
    margin: 0;
  }
  .close-modal-btn {
    background: none;
    border: none;
    font-size: 2rem;
    color: var(--text-lt);
    cursor: pointer;
    line-height: 1;
  }
  .close-modal-btn:hover {
    color: var(--danger);
  }
  .modal-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 1rem;
    align-items: start;
  }
  .inline-instrument-selector {
    margin-bottom: 2rem;
    background: #ffffff;
    padding: 1.5rem;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    border: 1px solid #e2e8f0;
  }
  .inline-selector-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-bottom: 1rem;
    flex-wrap: wrap;
  }
  .inline-selector-header h3 {
    margin: 0;
    color: #2c3e50;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
  }
  .inline-selector-hint {
    font-size: 0.85rem;
    color: #64748b;
    font-weight: 500;
  }
  .inline-selector-search-wrap {
    margin-bottom: 1rem;
  }
  .inline-selector-search-box {
    position: relative;
    display: flex;
    align-items: center;
  }
  .inline-selector-search-icon {
    position: absolute;
    left: 0.9rem;
    color: #64748b;
    font-size: 0.92rem;
    pointer-events: none;
  }
  .inline-selector-search-input {
    width: 100%;
    padding: 0.72rem 2.4rem 0.72rem 2.45rem;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.95rem;
    color: #1e293b;
    background: #f8fafc;
    transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
  }
  .inline-selector-search-input:focus {
    outline: none;
    border-color: #00796b;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(0, 121, 107, 0.12);
  }
  .inline-selector-search-clear {
    position: absolute;
    right: 0.65rem;
    background: #e2e8f0;
    color: #475569;
    border: none;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    transition: background 0.15s, color 0.15s;
  }
  .inline-selector-search-clear:hover {
    background: #cbd5e1;
    color: #0f172a;
  }
  .inline-selector-empty {
    text-align: center;
    padding: 1.25rem;
    color: #64748b;
    font-size: 0.92rem;
    font-weight: 500;
    background: #f8fafc;
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    margin-bottom: 1rem;
  }
  .instrument-select-item {
    display: flex;
    flex-direction: column;
    border-radius: 6px;
    transition: box-shadow 0.2s ease;
  }
  .modal-card {
    background: #f8fafc;
    border: 1.5px solid #e2e8f0;
    border-radius: 6px;
    padding: 1rem;
    text-align: center;
    cursor: pointer;
    font-weight: 500;
    color: #334155;
    transition: all 0.2s ease;
    width: 100%;
    font-family: inherit;
    font-size: 0.95rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
  }
  .modal-card:hover {
    background: #f0fdfa;
    color: #00796b;
    border-color: #00796b;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 121, 107, 0.14);
  }
  .instrument-card-check {
    display: none;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
    font-size: 0.72rem;
    flex-shrink: 0;
  }
  .instrument-select-item.is-selected {
    box-shadow: 0 4px 12px rgba(0, 121, 107, 0.16);
  }
  .instrument-select-item.is-selected .modal-card {
    background: #00796b;
    color: #ffffff;
    border-color: #00796b;
    border-bottom-left-radius: 0;
    border-bottom-right-radius: 0;
    transform: none;
    box-shadow: none;
    font-weight: 600;
  }
  .instrument-select-item.is-selected .instrument-card-check {
    display: inline-flex;
  }
  .instrument-qty-control {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.55rem 0.75rem;
    background: #f0fdfa;
    border: 1.5px solid #00796b;
    border-top: none;
    border-bottom-left-radius: 6px;
    border-bottom-right-radius: 6px;
    flex-wrap: wrap;
  }
  .instrument-select-item.is-selected .instrument-qty-control {
    display: flex;
  }
  .instrument-qty-label {
    font-size: 0.78rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #004d40;
  }
  .instrument-qty-stepper {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
  }
  .qty-btn {
    width: 28px;
    height: 28px;
    border-radius: 4px;
    border: 1px solid #99f6e4;
    background: #ffffff;
    color: #00796b;
    font-weight: 700;
    font-size: 0.75rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s, color 0.15s, border-color 0.15s;
  }
  .qty-btn:hover:not(:disabled) {
    background: #00796b;
    color: #ffffff;
    border-color: #00796b;
  }
  .qty-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
  }
  .qty-input {
    width: 40px;
    height: 28px;
    text-align: center;
    border: 1px solid #cbd5e1;
    border-radius: 4px;
    font-weight: 700;
    font-size: 0.88rem;
    color: #1e293b;
    background: #ffffff;
    -moz-appearance: textfield;
  }
  .qty-input::-webkit-outer-spin-button,
  .qty-input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
  }
  .inline-selector-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-top: 1.5rem;
    padding-top: 1.1rem;
    border-top: 1.5px solid #e2e8f0;
    flex-wrap: wrap;
  }
  .inline-selector-summary-wrap {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    flex-wrap: wrap;
  }
  .inline-selector-summary {
    font-size: 0.92rem;
    font-weight: 600;
    color: #475569;
  }
  .btn-clear-selection {
    background: none;
    border: none;
    color: #dc2626;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    padding: 0.25rem 0.4rem;
    text-decoration: underline;
    display: none;
  }
  .btn-clear-selection.visible {
    display: inline-block;
  }
  .btn-add-selected {
    background: #00796b;
    color: #ffffff;
    border: none;
    padding: 0.78rem 1.4rem;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
    font-size: 0.95rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition: background 0.2s, opacity 0.2s, transform 0.15s;
    box-shadow: 0 2px 6px rgba(0, 121, 107, 0.2);
  }
  .btn-add-selected:hover:not(:disabled) {
    background: #00695c;
    transform: translateY(-1px);
  }
  .btn-add-selected:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    box-shadow: none;
  }

  @keyframes slideIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
  }
  @keyframes modalScaleIn {
    from { opacity: 0; transform: scale(0.95); }
    to { opacity: 1; transform: scale(1); }
  }

  /* Floating Back to Top Button */
  .back-to-top-btn {
    position: fixed;
    bottom: 90px;
    right: 20px;
    background: #00796b;
    color: #ffffff;
    border: none;
    width: 45px;
    height: 45px;
    border-radius: 50%;
    cursor: pointer;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
    display: none; /* Shown dynamically via scroll event */
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    z-index: 6000; /* Must be higher than global-actions-bar z-index of 5000 */
    transition: all 0.2s ease;
  }
  .back-to-top-btn:hover {
    background: #004d40;
    transform: translateY(-3px);
  }

  @media (max-width: 768px) {
    .trial-hero {
      padding: 1rem !important;
      margin-bottom: 1.25rem;
    }
    .company-card {
      padding: 1rem;
      margin-bottom: 1.25rem;
    }
    .instrument-card-header {
      padding: 0.85rem 1rem;
      flex-wrap: wrap;
      gap: 0.65rem;
    }
    .instrument-actions-group {
      width: 100%;
      flex-wrap: wrap;
      gap: 0.45rem;
    }
    .instrument-action-btn {
      padding: 0.45rem 0.75rem;
      font-size: 0.8rem;
    }
    .global-actions-bar {
      bottom: 72px;
      padding: 0.75rem 0.9rem;
    }
    .actions-content {
      flex-direction: column;
      align-items: stretch;
      gap: 0.65rem;
    }
    .selected-count {
      font-size: 0.95rem;
    }
    .global-buttons {
      flex-wrap: wrap;
      gap: 0.5rem;
    }
    .global-btn {
      flex: 1 1 calc(50% - 0.5rem);
      justify-content: center;
      padding: 0.6rem 0.75rem;
      font-size: 0.82rem;
    }
    .instrument-modal {
      padding: 1.25rem;
    }
    .inline-instrument-selector {
      padding: 1rem;
    }
    .modal-grid {
      grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
      gap: 0.75rem;
    }
    .instrument-qty-control {
      padding: 0.45rem 0.55rem;
      gap: 0.35rem;
      justify-content: center;
    }
    .qty-btn {
      width: 26px;
      height: 26px;
    }
    .qty-input {
      width: 34px;
      height: 26px;
    }
    .inline-selector-footer {
      flex-direction: column;
      align-items: stretch;
    }
    .btn-add-selected {
      width: 100%;
    }
    .back-to-top-btn {
      bottom: 145px;
      right: 12px;
      width: 40px;
      height: 40px;
    }
  }
</style>

<!-- Preload images to browser cache for instant PDF rendering -->
<div style="display: none;">
  <img src="header.jpeg" alt="preload">
  <img src="footer.jpeg" alt="preload">
  <img src="stamp.jpeg" alt="preload">
  <img src="sign.jpeg" alt="preload">
  <img src="assets/images/logo.png" alt="preload">
</div>

<div class="page-wrapper">
  <!-- Secondary Menu Bar -->
  <div class="secondary-menu-bar" style="display: flex; justify-content: space-between; align-items: center; gap: 1.5rem; padding: 0.8rem 1.5rem; background: var(--accent-lt); border: 1.5px solid var(--border); border-radius: var(--radius); max-width: 1100px; margin: 1.5rem auto 0; flex-wrap: wrap; box-shadow: 0 4px 12px rgba(0, 121, 107, 0.02);">
    <!-- Page Title & Back -->
    <div style="display: flex; align-items: center; gap: 1rem;">
      <button type="button" onclick="window.history.back()" class="instrument-action-btn btn-print" style="padding: 0.4rem 0.8rem; border-radius: var(--radius); font-weight: 700; display: inline-flex; align-items: center; gap: 0.4rem; font-size: 12px; cursor: pointer; box-shadow: var(--shadow-sm);">
        <i class="fas fa-arrow-left"></i> Back
      </button>
      <h2 style="font-size: 1.25rem; font-weight: 700; color: #00796b; margin: 0; display: flex; align-items: center; gap: 0.5rem;">
        <i class="fas fa-plus-circle" style="font-size: 1.1rem;"></i> Create New Calibration Report
      </h2>
    </div>
  </div>

  <div class="container" style="padding: 2rem 1rem; max-width: 1100px; margin: 0 auto;">
    
    <!-- Company Details Card -->
    <div class="company-card">
      <h3><i class="fas fa-building"></i> Company / Party Details</h3>
      
      <div class="form-row" style="display: flex; gap: 1.5rem; flex-wrap: wrap;">
        <!-- Company Name (Autocomplete) -->
        <div class="form-group" style="flex: 2; min-width: 250px;">
          <label for="parentCompanyName" style="display: block; margin-bottom: 0.5rem; font-weight: 700; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; color: #2c3e50;">Company Name:</label>
          <div class="autocomplete-wrapper">
            <input 
              type="text" 
              id="parentCompanyName" 
              placeholder="Start typing to search..." 
              autocomplete="off"
              style="width: 100%; padding: 0.75rem; border: 1.5px solid #d1d9e6; border-radius: 6px; font-size: 1rem; color: #2c3e50;"
            >
          </div>
        </div>

        <!-- Site Location -->
        <div class="form-group" style="flex: 2; min-width: 200px;">
          <label for="parentSiteLocation" style="display: block; margin-bottom: 0.5rem; font-weight: 700; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; color: #2c3e50;">Site Location:</label>
          <input 
            type="text" 
            id="parentSiteLocation" 
            placeholder="e.g., Ahmedabad Plant" 
            style="width: 100%; padding: 0.75rem; border: 1.5px solid #d1d9e6; border-radius: 6px; font-size: 1rem; color: #2c3e50;"
          >
        </div>

        <!-- Calibration Date -->
        <div class="form-group" style="flex: 1; min-width: 150px;">
          <label for="parentCalibrationDate" style="display: block; margin-bottom: 0.5rem; font-weight: 700; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; color: #2c3e50;">Date of Calibration:</label>
          <input 
            type="date" 
            id="parentCalibrationDate" 
            style="width: 100%; padding: 0.75rem; border: 1.5px solid #d1d9e6; border-radius: 6px; font-size: 1rem; color: #2c3e50;"
          >
        </div>

        <!-- Next Calibration Date -->
        <div class="form-group" style="flex: 1; min-width: 150px;">
          <label for="parentNextCalibrationDate" style="display: block; margin-bottom: 0.5rem; font-weight: 700; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; color: #2c3e50;">Next Suggested Date:</label>
          <input 
            type="date" 
            id="parentNextCalibrationDate" 
            style="width: 100%; padding: 0.75rem; border: 1.5px solid #d1d9e6; border-radius: 6px; font-size: 1rem; color: #2c3e50;"
          >
        </div>
    </div>

    <!-- Add Instrument Toggle Button (Right Aligned) -->
    <div style="display: flex; justify-content: flex-end; margin-bottom: 1rem;">
      <button id="btnToggleInstrumentList" type="button" style="background: #00796b; color: white; border: none; padding: 0.75rem 1.2rem; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: 0.9rem; transition: background 0.2s;">
        <i class="fas fa-plus-circle" style="margin-right: 0.5rem;"></i> Select Instrument
      </button>
    </div>

    <!-- Inline Instrument Selector (Hidden by default) -->
    <div class="inline-instrument-selector" id="inlineInstrumentSelector" style="display: none;">
      <div class="inline-selector-header">
        <h3><i class="fas fa-list"></i> Select Instruments to Add</h3>
        <span class="inline-selector-hint">Click instruments to select, adjust quantities, then add below</span>
      </div>
      <div class="inline-selector-search-wrap">
        <div class="inline-selector-search-box">
          <i class="fas fa-search inline-selector-search-icon" aria-hidden="true"></i>
          <input
            type="text"
            id="instrumentSelectorSearch"
            class="inline-selector-search-input"
            placeholder="Search instruments to add..."
            autocomplete="off"
            aria-label="Search instruments to add"
          >
          <button
            type="button"
            id="btnClearInstrumentSearch"
            class="inline-selector-search-clear"
            title="Clear search"
            aria-label="Clear search"
            style="display: none;"
          >
            <i class="fas fa-times"></i>
          </button>
        </div>
      </div>
      <div id="instrumentSearchEmptyState" class="inline-selector-empty" style="display: none;">
        No instruments match "<span id="instrumentSearchEmptyTerm"></span>".
      </div>
      <div class="modal-grid">
        <?php foreach ($types as $t): ?>
          <div class="instrument-select-item" data-slug="<?= htmlspecialchars($t['slug']) ?>" data-label="<?= htmlspecialchars($t['label']) ?>">
            <button type="button" class="modal-card inline-card" data-slug="<?= htmlspecialchars($t['slug']) ?>" data-label="<?= htmlspecialchars($t['label']) ?>" aria-pressed="false">
              <span class="instrument-card-check" aria-hidden="true"><i class="fas fa-check"></i></span>
              <span class="instrument-card-label"><?= htmlspecialchars($t['label']) ?></span>
            </button>
            <div class="instrument-qty-control" aria-hidden="true">
              <span class="instrument-qty-label">Quantity</span>
              <div class="instrument-qty-stepper">
                <button type="button" class="qty-btn qty-dec" aria-label="Decrease quantity for <?= htmlspecialchars($t['label']) ?>" disabled>
                  <i class="fas fa-minus"></i>
                </button>
                <input type="number" class="qty-input" value="1" min="1" max="50" inputmode="numeric" aria-label="Quantity for <?= htmlspecialchars($t['label']) ?>">
                <button type="button" class="qty-btn qty-inc" aria-label="Increase quantity for <?= htmlspecialchars($t['label']) ?>">
                  <i class="fas fa-plus"></i>
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="inline-selector-footer">
        <div class="inline-selector-summary-wrap">
          <span class="inline-selector-summary" id="selectedInstrumentsSummary">No instruments selected</span>
          <button type="button" class="btn-clear-selection" id="btnClearInstrumentSelection">Clear selection</button>
        </div>
        <button type="button" class="btn-add-selected" id="btnAddSelectedInstruments" disabled>
          <i class="fas fa-plus-circle"></i> Add Selected Instruments
        </button>
      </div>
    </div>

    <!-- Active Instruments List -->
    <div id="activeInstrumentsContainer">
      <!-- Embedded Instrument cards will load dynamically here -->
    </div>

    <!-- Bottom Add Instrument Button Container -->
    <div id="bottomAddInstrumentContainer" style="display: none; justify-content: center; margin-top: 2rem; margin-bottom: 2rem;">
      <button id="btnBottomSelectInstrument" type="button" style="background: #00796b; color: white; border: none; padding: 0.85rem 1.5rem; border-radius: 6px; cursor: pointer; font-weight: 600; font-size: 0.95rem; transition: background 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.05); outline: none;">
        <i class="fas fa-plus-circle" style="margin-right: 0.5rem;"></i> Select & Add Another Instrument
      </button>
    </div>

    <!-- Global Unsaved Reminder -->
    <div id="globalUnsavedReminder" style="display: none; background: #fff3cd; color: #856404; padding: 1rem; border-radius: 6px; border: 1px solid #ffeeba; text-align: center; margin-top: 1.5rem; margin-bottom: 2rem; font-weight: 500;">
      ⚠️ Please save your certificates before leaving this page.
    </div>

  </div>
</div>

<!-- Floating Global Actions Bar -->
<div class="global-actions-bar" id="globalActionsBar">
  <div class="actions-content">
    <span class="selected-count"><span id="selectedCountText">0</span> Instrument(s) Added</span>
    <div class="global-buttons">
      <button class="global-btn btn-preview-all" type="button" onclick="previewAllCertificates()">
        <i class="fas fa-eye"></i> Preview Combined PDF
      </button>
      <button class="global-btn btn-print-all" type="button" onclick="printAllCertificates()">
        <i class="fas fa-print"></i> Print Combined PDF
      </button>
      <button class="global-btn btn-print-all" type="button" onclick="shareUnifiedPDF()" style="background: #e0f2fe; color: #0369a1;">
        <i class="fas fa-share-alt"></i> Share Combined PDF
      </button>
      <button class="global-btn btn-save-all" type="button" onclick="saveAllCertificates()">
        <i class="fas fa-save"></i> Save All
      </button>
    </div>
  </div>
</div>

<!-- Autocomplete & Dynamic Iframe Logic -->
<script>
window.baseCertificateNumbers = {};

window.incrementCertificateNo = function(no) {
  const match = no.match(/^(.*?)(\d+)$/);
  if (match) {
    const prefix = match[1];
    const numStr = match[2];
    const nextNum = parseInt(numStr, 10) + 1;
    const paddedNum = String(nextNum).padStart(numStr.length, '0');
    return prefix + paddedNum;
  }
  return no;
};

window.getUniqueCertificateNumber = function(slug, baseNumber, currentWindow) {
  let candidate = baseNumber;
  let isUnique = false;
  
  let attempts = 0;
  while (!isUnique && attempts < 100) {
    attempts++;
    let foundCollision = false;
    const iframes = document.querySelectorAll('.instrument-iframe');
    for (let i = 0; i < iframes.length; i++) {
      const iframe = iframes[i];
      try {
        const iframeWindow = iframe.contentWindow;
        if (iframeWindow && iframeWindow !== currentWindow && iframeWindow.INSTRUMENT_SLUG === slug) {
          const iframeDoc = iframe.contentDocument || iframeWindow.document;
          const certNumInput = iframeDoc.getElementById('certificateNumber');
          if (certNumInput && certNumInput.value === candidate) {
            foundCollision = true;
            break;
          }
        }
      } catch (e) {
        // Safe catch for iframe loading states
      }
    }
    if (foundCollision) {
      candidate = window.incrementCertificateNo(candidate);
    } else {
      isUnique = true;
    }
  }
  return isUnique ? candidate : baseNumber;
};

window.resequenceCertificateNumbers = function() {
  const iframes = document.querySelectorAll('.instrument-iframe');
  const slugCounts = {};
  
  iframes.forEach(iframe => {
    try {
      const iframeWindow = iframe.contentWindow;
      if (!iframeWindow) return;
      const slug = iframeWindow.INSTRUMENT_SLUG;
      if (!slug || !window.baseCertificateNumbers[slug]) return;
      
      const doc = iframe.contentDocument || iframeWindow.document;
      const certNumInput = doc.getElementById('certificateNumber');
      if (!certNumInput) return;
      
      // Calculate what this iframe's number SHOULD be based on its absolute position
      if (slugCounts[slug] === undefined) slugCounts[slug] = 0;
      
      let expectedNo = window.baseCertificateNumbers[slug];
      for(let i=0; i<slugCounts[slug]; i++) {
        expectedNo = window.incrementCertificateNo(expectedNo);
      }
      
      slugCounts[slug]++;
      
      // Check if the current input value shares the same prefix as the base number.
      // If it doesn't, the user heavily customized it (e.g. changed "AL-" to "SPECIAL-")
      // so we should probably not overwrite it to be safe. But if the prefix matches,
      // it means it's still using the standard auto-generated pattern.
      const basePrefix = window.baseCertificateNumbers[slug].replace(/\d+$/, '');
      const currentPrefix = certNumInput.value.replace(/\d+$/, '');
      
      if (currentPrefix === basePrefix && certNumInput.value !== expectedNo) {
         certNumInput.value = expectedNo;
         certNumInput.dispatchEvent(new Event('input', { bubbles: true }));
         certNumInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
    } catch(e) {}
  });
};

// Replaced custom autocomplete with header.php datalist

// Toggle logic for inline instrument selector
const btnToggleInstrumentList = document.getElementById('btnToggleInstrumentList');
const inlineInstrumentSelector = document.getElementById('inlineInstrumentSelector');
const instrumentSelectorSearchEl = document.getElementById('instrumentSelectorSearch');
const btnClearInstrumentSearchEl = document.getElementById('btnClearInstrumentSearch');
const instrumentSearchEmptyEl = document.getElementById('instrumentSearchEmptyState');
const instrumentSearchEmptyTermEl = document.getElementById('instrumentSearchEmptyTerm');

function filterInstrumentSelectorCards(queryStr) {
  const query = String(queryStr || '').trim().toLowerCase();
  const items = document.querySelectorAll('#inlineInstrumentSelector .instrument-select-item');
  let visibleCount = 0;

  items.forEach(item => {
    const label = (item.getAttribute('data-label') || '').toLowerCase();
    const slug  = (item.getAttribute('data-slug') || '').toLowerCase().replace(/_/g, ' ');
    const matched = query === '' || label.includes(query) || slug.includes(query);
    item.style.display = matched ? 'flex' : 'none';
    if (matched) visibleCount++;
  });

  if (btnClearInstrumentSearchEl) {
    btnClearInstrumentSearchEl.style.display = query !== '' ? 'inline-flex' : 'none';
  }
  if (instrumentSearchEmptyEl) {
    instrumentSearchEmptyEl.style.display = (query !== '' && visibleCount === 0) ? 'block' : 'none';
  }
  if (instrumentSearchEmptyTermEl) {
    instrumentSearchEmptyTermEl.textContent = String(queryStr || '').trim();
  }
}

function resetInstrumentSelectorSearch() {
  if (instrumentSelectorSearchEl) {
    instrumentSelectorSearchEl.value = '';
  }
  filterInstrumentSelectorCards('');
}

if (instrumentSelectorSearchEl) {
  instrumentSelectorSearchEl.addEventListener('input', function() {
    filterInstrumentSelectorCards(this.value);
  });
}

if (btnClearInstrumentSearchEl) {
  btnClearInstrumentSearchEl.addEventListener('click', function() {
    resetInstrumentSelectorSearch();
    if (instrumentSelectorSearchEl) instrumentSelectorSearchEl.focus();
  });
}

if (btnToggleInstrumentList && inlineInstrumentSelector) {
  btnToggleInstrumentList.addEventListener('click', () => {
    if (inlineInstrumentSelector.style.display === 'none') {
      inlineInstrumentSelector.style.display = 'block';
      if (instrumentSelectorSearchEl) {
        setTimeout(() => instrumentSelectorSearchEl.focus(), 40);
      }
    } else {
      inlineInstrumentSelector.style.display = 'none';
    }
  });
}

// ── 4. Multi-Select & Dynamically Add Instrument Iframes ──────────────
const container = document.getElementById('activeInstrumentsContainer');
const MAX_INSTRUMENT_QTY = 50;
const selectedInstrumentsMap = new Map();
const selectedSummaryEl = document.getElementById('selectedInstrumentsSummary');
const btnClearSelectionEl = document.getElementById('btnClearInstrumentSelection');
const btnAddSelectedEl = document.getElementById('btnAddSelectedInstruments');

function clampInstrumentQty(val) {
  const parsed = parseInt(val, 10);
  if (isNaN(parsed) || parsed < 1) return 1;
  return Math.min(MAX_INSTRUMENT_QTY, parsed);
}

function addInstrumentFormCard(slug, label) {
  activeIframeId++;
  const uniqueId = `iframe_inst_${activeIframeId}`;

  const wrapper = document.createElement('div');
  wrapper.className = 'instrument-wrapper-card';
  wrapper.id = `card_${uniqueId}`;

  wrapper.innerHTML = `
    <div class="instrument-card-header">
      <h3><i class="fas fa-microscope" style="color:var(--primary);"></i> <span class="instrument-header-title"></span></h3>
      <div class="instrument-actions-group">
        <div class="more-actions-dropdown">
          <button class="instrument-action-btn btn-more" type="button" onclick="toggleMoreActionsDropdown('${uniqueId}')">
            <i class="fas fa-cog"></i> Actions
          </button>
          <div class="dropdown-menu" id="dropdown_${uniqueId}">
            <button class="dropdown-item" type="button" onclick="triggerIframeAction('${uniqueId}', 'share')">
              <i class="fas fa-paper-plane"></i> Share PDF
            </button>
            <button class="dropdown-item" type="button" onclick="triggerIframeAction('${uniqueId}', 'sticker')">
              <i class="fas fa-tag"></i> Generate Sticker
            </button>
            <button class="dropdown-item btn-dl-sticker" type="button" id="dl_sticker_btn_${uniqueId}" onclick="triggerIframeAction('${uniqueId}', 'downloadSticker')" style="display: none;">
              <i class="fas fa-download"></i> Download Sticker
            </button>
          </div>
        </div>
        <button class="remove-instrument-btn" type="button" onclick="removeInstrument('${uniqueId}')">
          <i class="fas fa-trash"></i> Remove
        </button>
      </div>
    </div>
    <iframe 
      src="certificates/${encodeURIComponent(slug)}.php?embed=true&v=1.4" 
      id="${uniqueId}" 
      class="instrument-iframe" 
      onload="initEmbeddedIframe('${uniqueId}')"
    ></iframe>
  `;

  const titleEl = wrapper.querySelector('.instrument-header-title');
  if (titleEl) {
    titleEl.textContent = `${label} Certificate`;
  }

  container.appendChild(wrapper);
  return wrapper;
}

function syncInstrumentSelectItemUI(item, isSelected, qty, preserveInputValue) {
  item.classList.toggle('is-selected', isSelected);

  const cardBtn = item.querySelector('.modal-card');
  const qtyControl = item.querySelector('.instrument-qty-control');
  const qtyInput = item.querySelector('.qty-input');
  const decBtn = item.querySelector('.qty-dec');
  const incBtn = item.querySelector('.qty-inc');

  if (cardBtn) cardBtn.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
  if (qtyControl) qtyControl.setAttribute('aria-hidden', isSelected ? 'false' : 'true');
  if (qtyInput && !preserveInputValue) qtyInput.value = String(qty);
  if (decBtn) decBtn.disabled = !isSelected || qty <= 1;
  if (incBtn) incBtn.disabled = !isSelected || qty >= MAX_INSTRUMENT_QTY;
}

function updateSelectedInstrumentsSummary() {
  const instrumentCount = selectedInstrumentsMap.size;
  let totalForms = 0;
  selectedInstrumentsMap.forEach(entry => {
    totalForms += entry.qty;
  });

  if (selectedSummaryEl) {
    if (instrumentCount === 0) {
      selectedSummaryEl.textContent = 'No instruments selected';
    } else {
      const instWord = instrumentCount === 1 ? 'instrument' : 'instruments';
      const formWord = totalForms === 1 ? 'form' : 'forms';
      selectedSummaryEl.textContent = `${instrumentCount} ${instWord} selected (${totalForms} ${formWord})`;
    }
  }

  if (btnClearSelectionEl) {
    btnClearSelectionEl.classList.toggle('visible', instrumentCount > 0);
  }

  if (btnAddSelectedEl) {
    btnAddSelectedEl.disabled = totalForms === 0;
    btnAddSelectedEl.innerHTML = totalForms > 0
      ? `<i class="fas fa-plus-circle"></i> Add Selected Instruments (${totalForms})`
      : `<i class="fas fa-plus-circle"></i> Add Selected Instruments`;
  }
}

function clearInstrumentSelections() {
  selectedInstrumentsMap.clear();
  document.querySelectorAll('.instrument-select-item').forEach(item => {
    syncInstrumentSelectItemUI(item, false, 1, false);
  });
  updateSelectedInstrumentsSummary();
}

document.querySelectorAll('.instrument-select-item').forEach(item => {
  const slug = item.getAttribute('data-slug');
  const label = item.getAttribute('data-label');
  const cardBtn = item.querySelector('.modal-card');
  const decBtn = item.querySelector('.qty-dec');
  const incBtn = item.querySelector('.qty-inc');
  const qtyInput = item.querySelector('.qty-input');

  if (cardBtn) {
    cardBtn.addEventListener('click', function() {
      if (selectedInstrumentsMap.has(slug)) {
        selectedInstrumentsMap.delete(slug);
        syncInstrumentSelectItemUI(item, false, 1, false);
      } else {
        selectedInstrumentsMap.set(slug, { slug, label, qty: 1 });
        syncInstrumentSelectItemUI(item, true, 1, false);
      }
      updateSelectedInstrumentsSummary();
    });
  }

  if (decBtn) {
    decBtn.addEventListener('click', function(e) {
      e.stopPropagation();
      const entry = selectedInstrumentsMap.get(slug);
      if (!entry) return;
      entry.qty = clampInstrumentQty(entry.qty - 1);
      syncInstrumentSelectItemUI(item, true, entry.qty, false);
      updateSelectedInstrumentsSummary();
    });
  }

  if (incBtn) {
    incBtn.addEventListener('click', function(e) {
      e.stopPropagation();
      const entry = selectedInstrumentsMap.get(slug);
      if (!entry) return;
      entry.qty = clampInstrumentQty(entry.qty + 1);
      syncInstrumentSelectItemUI(item, true, entry.qty, false);
      updateSelectedInstrumentsSummary();
    });
  }

  if (qtyInput) {
    qtyInput.addEventListener('click', e => e.stopPropagation());

    qtyInput.addEventListener('input', function() {
      const entry = selectedInstrumentsMap.get(slug);
      if (!entry) return;
      const raw = this.value.trim();
      if (raw === '') {
        entry.qty = 1;
        syncInstrumentSelectItemUI(item, true, 1, true);
        updateSelectedInstrumentsSummary();
        return;
      }
      const nextQty = clampInstrumentQty(raw);
      entry.qty = nextQty;
      const exceededMax = parseInt(raw, 10) > MAX_INSTRUMENT_QTY;
      syncInstrumentSelectItemUI(item, true, nextQty, !exceededMax);
      updateSelectedInstrumentsSummary();
    });

    const finalizeQty = function() {
      const entry = selectedInstrumentsMap.get(slug);
      if (!entry) return;
      entry.qty = clampInstrumentQty(this.value);
      syncInstrumentSelectItemUI(item, true, entry.qty, false);
      updateSelectedInstrumentsSummary();
    };
    qtyInput.addEventListener('change', finalizeQty);
    qtyInput.addEventListener('blur', finalizeQty);
  }
});

if (btnClearSelectionEl) {
  btnClearSelectionEl.addEventListener('click', clearInstrumentSelections);
}

if (btnAddSelectedEl) {
  btnAddSelectedEl.addEventListener('click', function() {
    if (selectedInstrumentsMap.size === 0) return;

    let firstAddedCard = null;
    selectedInstrumentsMap.forEach(({ slug, label, qty }) => {
      const count = clampInstrumentQty(qty);
      for (let i = 0; i < count; i++) {
        const addedCard = addInstrumentFormCard(slug, label);
        if (!firstAddedCard) firstAddedCard = addedCard;
      }
    });

    updateGlobalActionsState();
    clearInstrumentSelections();
    resetInstrumentSelectorSearch();

    if (inlineInstrumentSelector) {
      inlineInstrumentSelector.style.display = 'none';
    }

    if (firstAddedCard) {
      firstAddedCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
}

function removeInstrument(uniqueId) {
  const card = document.getElementById(`card_${uniqueId}`);
  if (card && confirm('Are you sure you want to remove this instrument sub-form? Any unsaved inputs inside it will be lost.')) {
    card.remove();
    updateGlobalActionsState();
    if (typeof window.resequenceCertificateNumbers === 'function') {
      window.resequenceCertificateNumbers();
    }
  }
}

// â”€â”€ 5. Global Actions State & Bulk Handlers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function updateGlobalActionsState() {
  const container = document.getElementById('activeInstrumentsContainer');
  const bar = document.getElementById('globalActionsBar');
  const countText = document.getElementById('selectedCountText');
  const reminder = document.getElementById('globalUnsavedReminder');
  
  const count = container.querySelectorAll('.instrument-wrapper-card').length;
  if (countText) countText.textContent = count;
  
  if (count > 0) {
    bar.classList.add('active');
    if (reminder) reminder.style.display = 'block';
  } else {
    bar.classList.remove('active');
    if (reminder) reminder.style.display = 'none';
  }
  
  const bottomBtn = document.getElementById('bottomAddInstrumentContainer');
  if (bottomBtn) {
    bottomBtn.style.display = count > 0 ? 'flex' : 'none';
  }

  if (typeof updateBatchActionsLock === 'function') {
    updateBatchActionsLock();
  }
}

function validateAllForms() {
  const iframes = document.querySelectorAll('.instrument-iframe');
  for (let i = 0; i < iframes.length; i++) {
    const iframe = iframes[i];
    const iframeWindow = iframe.contentWindow;
    const iframeDoc = iframe.contentDocument || iframeWindow.document;
    const form = iframeDoc.getElementById('calibrationForm');
    const cardHeader = iframe.closest('.instrument-wrapper-card').querySelector('h3').textContent.trim();
    
    if (form && !form.checkValidity()) {
      alert(`Please fill all required fields in the "${cardHeader}" form.`);
      // Focus on the first invalid field inside the iframe
      const invalidField = form.querySelector(':invalid');
      if (invalidField) {
        iframe.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => {
          try {
            invalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
            invalidField.focus();
          } catch(e) {}
        }, 300);
      }
      return false;
    }
  }
  return true;
}

async function waitForIframeReady(iframe, timeoutMs = 8000) {
  const isReady = () => {
    try {
      const w = iframe.contentWindow;
      const d = iframe.contentDocument || (w && w.document);
      return Boolean(w && d && d.readyState === 'complete' && typeof w.getFormDetails === 'function');
    } catch (e) {
      return false;
    }
  };
  if (isReady()) return;

  await new Promise((resolve) => {
    const start = Date.now();
    const timer = setInterval(() => {
      if (isReady() || Date.now() - start >= timeoutMs) {
        clearInterval(timer);
        resolve();
      }
    }, 80);
  });
}

async function generateUnifiedPDF(includeLetterhead = true) {
  const iframes = document.querySelectorAll('.instrument-iframe');
  if (iframes.length === 0) {
    alert('No instrument certificates have been added yet.');
    return null;
  }

  for (let i = 0; i < iframes.length; i++) {
    await waitForIframeReady(iframes[i]);
  }

  if (!validateAllForms()) return null;

  const pdfLibObj = window.PDFLib || (typeof PDFLib !== 'undefined' ? PDFLib : null);

  // Preferred path: build each instrument in its own isolated jsPDF document and merge via pdf-lib.
  // This avoids shared jsPDF/autoTable page-index corruption on multi-instrument bulk previews.
  if (pdfLibObj && pdfLibObj.PDFDocument) {
    const mergedPdf = await pdfLibObj.PDFDocument.create();
    const buildErrors = [];

    for (let i = 0; i < iframes.length; i++) {
      const iframe = iframes[i];
      const iframeWindow = iframe.contentWindow;
      const cardHeader = iframe.closest('.instrument-wrapper-card')?.querySelector('h3')?.textContent?.trim() || `Instrument #${i + 1}`;

      try {
        const JsPdfCtor = (iframeWindow.jspdf && iframeWindow.jspdf.jsPDF)
          || (window.jspdf && window.jspdf.jsPDF);
        if (!JsPdfCtor) {
          throw new Error('jsPDF library not available.');
        }

        if (includeLetterhead && typeof iframeWindow.prepareImages === 'function') {
          try { await iframeWindow.prepareImages(); } catch (e) {}
        }

        const doc = new JsPdfCtor({ orientation: 'p', unit: 'mm', format: 'a4' });
        const details = (typeof iframeWindow.safeGetFormDetails === 'function')
          ? iframeWindow.safeGetFormDetails()
          : (typeof iframeWindow.getFormDetails === 'function' ? iframeWindow.getFormDetails() : {});

        if (typeof iframeWindow.safeAddCertificateDetails === 'function') {
          iframeWindow.safeAddCertificateDetails(doc, details);
        } else if (typeof iframeWindow.addCertificateDetails === 'function') {
          iframeWindow.addCertificateDetails(doc, details);
        } else {
          throw new Error('Certificate template renderer not loaded yet.');
        }

        if (includeLetterhead) {
          if (typeof iframeWindow.applyLetterhead === 'function') {
            await iframeWindow.applyLetterhead(doc);
          } else if (typeof iframeWindow.addImg === 'function') {
            iframeWindow.addImg(doc, details);
          }
        }

        const addQR = iframeWindow.addQRCodeToPDF || window.addQRCodeToPDF;
        if (typeof addQR === 'function') {
          addQR(doc, details.certificateNumber);
        }

        // Always copy bytes into a fresh parent-realm Uint8Array/ArrayBuffer so pdf-lib never rejects cross-realm iframe buffers
        const rawPdfOutput = doc.output('arraybuffer');
        let pdfBytes;
        if (rawPdfOutput && typeof rawPdfOutput.byteLength === 'number') {
          pdfBytes = new Uint8Array(rawPdfOutput).slice();
        } else {
          const fallbackBlob = doc.output('blob');
          pdfBytes = new Uint8Array(await fallbackBlob.arrayBuffer()).slice();
        }
        if (!pdfBytes || pdfBytes.byteLength === 0) {
          throw new Error('Generated PDF was empty.');
        }
        const subDoc = await pdfLibObj.PDFDocument.load(pdfBytes);
        const copiedPages = await mergedPdf.copyPages(subDoc, subDoc.getPageIndices());
        copiedPages.forEach(p => mergedPdf.addPage(p));
      } catch (err) {
        console.error(`Failed to draw PDF page for ${cardHeader}:`, err);
        buildErrors.push(`${cardHeader}: ${err.message || err}`);
      }
    }

    if (buildErrors.length > 0) {
      throw new Error(buildErrors.join(' | '));
    }
    if (mergedPdf.getPageCount() === 0) {
      throw new Error('Could not render any certificate pages.');
    }

    const mergedBytes = await mergedPdf.save();
    const mergedBlob = new Blob([mergedBytes], { type: 'application/pdf' });
    return {
      _blob: mergedBlob,
      output(type) {
        if (type === 'bloburi') return URL.createObjectURL(mergedBlob);
        if (type === 'arraybuffer') return mergedBytes.buffer;
        return mergedBlob;
      }
    };
  }

  // Legacy fallback if PDFLib is unavailable
  const { jsPDF } = window.jspdf;
  const doc = new jsPDF({ orientation: 'p', unit: 'mm', format: 'a4' });
  const orgAddPage = doc.addPage;
  const orgSetPage = doc.setPage;
  const orgGetPages = doc.internal.getNumberOfPages;

  for (let i = 0; i < iframes.length; i++) {
    const iframe = iframes[i];
    const iframeWindow = iframe.contentWindow;
    if (includeLetterhead && typeof iframeWindow.prepareImages === 'function') {
      try { await iframeWindow.prepareImages(); } catch (e) {}
    }
    if (i > 0) doc.addPage();
    const currentStartPage = doc.internal.getNumberOfPages();
    doc.setPage(currentStartPage);
    let pageCount = 1;
    doc.addPage = function(...args) {
      const res = orgAddPage.apply(doc, args);
      pageCount++;
      return res;
    };
    doc.setPage = function(pageNum) {
      return orgSetPage.call(doc, currentStartPage + pageNum - 1);
    };
    doc.internal.getNumberOfPages = function() {
      return pageCount;
    };

    try {
      delete doc.certificatePageNumbers;
      const details = typeof iframeWindow.getFormDetails === 'function' ? iframeWindow.getFormDetails() : {};
      if (typeof iframeWindow.addCertificateDetails === 'function') {
        iframeWindow.addCertificateDetails(doc, details);
      } else if (typeof iframeWindow.safeAddCertificateDetails === 'function') {
        iframeWindow.safeAddCertificateDetails(doc, details);
      }
      if (includeLetterhead && typeof iframeWindow.applyLetterhead === 'function') {
        await iframeWindow.applyLetterhead(doc);
      }
      const addQR = iframeWindow.addQRCodeToPDF || window.addQRCodeToPDF;
      if (typeof addQR === 'function') addQR(doc, details.certificateNumber);
    } finally {
      delete doc.certificatePageNumbers;
      doc.addPage = orgAddPage;
      doc.setPage = orgSetPage;
      doc.internal.getNumberOfPages = orgGetPages;
    }
  }
  return doc;
}

async function previewAllCertificates() {
  if (!validateAllForms()) return;
  
  Loader.show('Generating unified preview...');
  try {
    const doc = await generateUnifiedPDF(true);
    if (!doc) {
      Loader.hide();
      return;
    }
    const pdfBlob = doc.output('blob');
    const pdfUrl  = URL.createObjectURL(pdfBlob);
    
    window.showGlobalPreviewModal(pdfUrl);
    Loader.hide();
  } catch (err) {
    console.error(err);
    Loader.error('Failed to generate preview: ' + err.message);
  }
}

async function printAllCertificates() {
  if (!validateAllForms()) return;
  
  Loader.show('Preparing unified print...');
  try {
    const doc = await generateUnifiedPDF(false);
    if (!doc) {
      Loader.hide();
      return;
    }
    const pdfBlob  = doc.output('blob');
    const pdfUrl   = URL.createObjectURL(pdfBlob);
    const printWindow = window.open(pdfUrl);
    setTimeout(() => {
      if (printWindow) {
        printWindow.print();
      } else {
        alert('Popup blocker prevented opening the print window. Please allow popups.');
      }
      setTimeout(() => URL.revokeObjectURL(pdfUrl), 5000);
    }, 500);
    Loader.success('Print dialog opened! 🖨️');
  } catch (err) {
    if (window.SHREEJI_DEBUG) console.error(err);
    Loader.error('Failed to print: ' + err.message);
  }
}

async function shareUnifiedPDF() {
  if (!validateAllForms()) return;
  
  Loader.show('Generating combined PDF to share...');
  try {
    const doc = await generateUnifiedPDF(true);
    if (!doc) {
      Loader.hide();
      return;
    }
    const pdfBlob = doc.output('blob');
    const pdfUrl = URL.createObjectURL(pdfBlob);
    
    const companyName = nameInput.value.replace(/[^a-zA-Z0-9]/g, '_') || 'company';
    const fileName = `Combined_Certificates_${companyName}.pdf`;
    const pdfFile = new File([pdfBlob], fileName, { type: "application/pdf" });
    
    if (navigator.share && navigator.canShare && navigator.canShare({ files: [pdfFile] })) {
      await navigator.share({
        files: [pdfFile],
        title: 'Calibration Certificates',
        text: `Calibration Certificates for ${nameInput.value}`
      });
      Loader.success('Shared successfully! ðŸ“¤');
    } else {
      window.open(pdfUrl);
      Loader.success('Opened in browser! ðŸ“¥');
    }
  } catch (err) {
    if (err.name !== 'AbortError') {
      Loader.error('Share failed: ' + err.message);
    } else {
      Loader.hide();
    }
  }
}

function saveIframePromise(iframe) {
  return new Promise((resolve, reject) => {
    let onSuccess, onError;
    
    onSuccess = (e) => {
      iframe.removeEventListener('iframeSaveSuccess', onSuccess);
      iframe.removeEventListener('iframeSaveError', onError);
      resolve(e.detail);
    };
    
    onError = (e) => {
      iframe.removeEventListener('iframeSaveSuccess', onSuccess);
      iframe.removeEventListener('iframeSaveError', onError);
      reject(e.detail);
    };
    
    iframe.addEventListener('iframeSaveSuccess', onSuccess);
    iframe.addEventListener('iframeSaveError', onError);
    
    // Trigger the save action click inside the iframe
    const iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
    const btn = iframeDoc.getElementById('uploadBtn');
    if (btn) {
      btn.click();
    } else {
      reject(new Error('Save button not found inside iframe.'));
    }
  });
}

async function saveAllCertificates(forceSave = false) {
  const saveBtn = document.querySelector('.btn-save-all');

  if (!validateAllForms()) {
    if (saveBtn) {
      saveBtn.disabled = false;
      saveBtn.innerHTML = '<i class="fas fa-save"></i> Save All';
    }
    return;
  }
  
  const iframes = document.querySelectorAll('.instrument-iframe');
  if (iframes.length === 0) {
    alert('No instrument certificates have been added yet.');
    if (saveBtn) {
      saveBtn.disabled = false;
      saveBtn.innerHTML = '<i class="fas fa-save"></i> Save All';
    }
    return;
  }
  
  // Verify company details are filled
  if (!nameInput.value.trim()) {
    alert('Please enter a Company Name first.');
    nameInput.focus();
    if (saveBtn) {
      saveBtn.disabled = false;
      saveBtn.innerHTML = '<i class="fas fa-save"></i> Save All';
    }
    return;
  }

  // If not forceSave, trigger unified preview modal first so preview is visible before saving
  if (!forceSave) {
    Loader.show('Generating unified preview for verification...');
    try {
      const doc = await generateUnifiedPDF(true);
      Loader.hide();
      if (doc) {
        const pdfBlob = doc.output('blob');
        const pdfUrl  = URL.createObjectURL(pdfBlob);
        window.showGlobalPreviewModal(pdfUrl, function() {
          saveAllCertificates(true);
        });
      } else {
        alert('Could not generate preview.');
      }
    } catch (err) {
      Loader.hide();
      alert('Error generating preview: ' + err.message);
    }
    if (saveBtn) {
      saveBtn.disabled = false;
      saveBtn.innerHTML = '<i class="fas fa-save"></i> Save All';
    }
    return;
  }

  if (saveBtn) {
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
  }

  Loader.show('Preparing certificate numbers...');
  let successCount = 0;
  let errorCount = 0;
  const errors = [];

  // Pre-fetch next certificate numbers once per distinct instrument slug to avoid serial round-trips
  const slugBaseCache = {};
  const uniqueSlugsToFetch = new Set();
  for (let i = 0; i < iframes.length; i++) {
    try {
      const w = iframes[i].contentWindow;
      const urlParams = new URLSearchParams(w.location.search);
      if (!urlParams.get('id') && !(w.CURRENT_CERT_ID) && w.INSTRUMENT_SLUG) {
        uniqueSlugsToFetch.add(w.INSTRUMENT_SLUG);
      }
    } catch (e) {}
  }

  await Promise.all(Array.from(uniqueSlugsToFetch).map(async (slug) => {
    try {
      const response = await fetch(SHREEJI_CONFIG.apiBase + '/get_next_certificate_number.php?instrument_type=' + encodeURIComponent(slug));
      const result = await response.json();
      if (result.success && result.next_certificate_number) {
        slugBaseCache[slug] = result.next_certificate_number;
      }
    } catch (e) {}
  }));

  // 1. Sequentially assign final unique certificate numbers & save each instrument certificate
  for (let i = 0; i < iframes.length; i++) {
    const iframe = iframes[i];
    const cardHeader = iframe.closest('.instrument-wrapper-card').querySelector('h3').textContent.trim();

    Loader.show(`Saving ${cardHeader} (${i + 1}/${iframes.length})...`);

    try {
      const iframeWindow = iframe.contentWindow;
      const iframeDoc = iframe.contentDocument || iframeWindow.document;
      const slug = iframeWindow.INSTRUMENT_SLUG;
      const certNumInput = iframeDoc.getElementById('certificateNumber');

      const urlParams = new URLSearchParams(iframeWindow.location.search);
      const isNew = !urlParams.get('id') && !iframeWindow.CURRENT_CERT_ID;

      if (isNew && slug && certNumInput && slugBaseCache[slug]) {
        let finalCertNo = slugBaseCache[slug];
        if (typeof window.getUniqueCertificateNumber === 'function') {
          finalCertNo = window.getUniqueCertificateNumber(slug, finalCertNo, iframeWindow);
        }
        certNumInput.value = finalCertNo;
        certNumInput.readOnly = true;
        certNumInput.dispatchEvent(new Event('input', { bubbles: true }));
        certNumInput.dispatchEvent(new Event('change', { bubbles: true }));
        slugBaseCache[slug] = window.incrementCertificateNo(finalCertNo);
      }

      // Temporarily disable window.open inside the iframe to prevent popup tabs during bulk save
      const originalOpen = iframeWindow.open;
      iframeWindow.open = function() { return null; };

      const result = await saveIframePromise(iframe);

      iframeWindow.open = originalOpen;
      if (result.success) {
        successCount++;
      } else {
        errorCount++;
        errors.push(`${cardHeader}: ${result.message || 'Unknown error'}`);
      }
    } catch (err) {
      errorCount++;
      errors.push(`${cardHeader}: ${err.message || err}`);
    }
  }

  if (errorCount === 0 && successCount > 0) {
    Loader.show('Generating combined PDF...');
    try {
      const doc = await generateUnifiedPDF(true);
      Loader.hide();
      if (doc) {
        const pdfBlob = doc.output('blob');
        const pdfUrl = URL.createObjectURL(pdfBlob);
        if (typeof Toast !== 'undefined') {
          Toast.success(`All ${successCount} certificate(s) saved successfully!`);
        }
        // Show finished combined PDF cleanly inside the in-page preview modal instead of opening a blank loading tab
        window.showGlobalPreviewModal(pdfUrl);
      } else if (typeof Loader !== 'undefined') {
        Loader.success(`Saved ${successCount} certificate(s) successfully!`);
      }
    } catch (pdfErr) {
      Loader.hide();
      if (typeof Loader !== 'undefined') Loader.success(`Saved ${successCount} certificate(s) successfully!`);
      if (window.SHREEJI_DEBUG) console.error('Failed to generate combined PDF:', pdfErr);
    }
    const unsavedBanner = document.getElementById('globalUnsavedReminder');
    if (unsavedBanner) unsavedBanner.style.display = 'none';
    if (typeof updateBatchActionsLock === 'function') updateBatchActionsLock();
  } else {
    Loader.hide();
    if (errorCount > 0) {
      alert(`Saved ${successCount} certificate(s).\nEncountered ${errorCount} error(s):\n- ${errors.join('\n- ')}`);
    }
  }

  if (saveBtn) {
    saveBtn.disabled = false;
    saveBtn.innerHTML = '<i class="fas fa-save"></i> Save All';
  }
}

// â”€â”€ Dropdown Actions & Loader Bridge â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function toggleMoreActionsDropdown(uniqueId) {
  const menu = document.getElementById(`dropdown_${uniqueId}`);
  if (!menu) return;
  
  // Close other dropdowns
  document.querySelectorAll('.dropdown-menu').forEach(m => {
    if (m.id !== `dropdown_${uniqueId}`) {
      m.classList.remove('show');
    }
  });
  
  menu.classList.toggle('show');
}

// Close dropdowns on outside click
document.addEventListener('click', function(e) {
  if (!e.target.closest('.more-actions-dropdown')) {
    document.querySelectorAll('.dropdown-menu').forEach(m => {
      m.classList.remove('show');
    });
  }
});

async function triggerIframeAction(iframeId, action) {
  const iframe = document.getElementById(iframeId);
  if (!iframe) return;
  
  if (action === 'save') {
    // Request directory permission on parent level first to satisfy user gesture requirement!
    /* Disabled local folder saving by user request
    if ('showDirectoryPicker' in window) {
      try {
        let dirHandle = await window.getSavedDirectoryHandle();
        if (!dirHandle) {
          dirHandle = await window.promptForDirectorySelection();
        }
        if (dirHandle) {
          const hasPerm = await window.verifyPermission(dirHandle, true);
          if (!hasPerm) {
             alert('Write permission is required to save certificates locally.');
             return;
          }
        } else {
          alert('Local storage base folder is required to save certificates.');
          return;
        }
      } catch (err) {
        if (window.SHREEJI_DEBUG) console.error('Local storage authorization failed on parent:', err);
        alert('Local storage access error: ' + err.message);
        return;
      }
    }
    */
  }
  
  try {
    const iframeWindow = iframe.contentWindow;
    const iframeDoc = iframe.contentDocument || iframeWindow.document;
    
    if (action === 'preview') {
      if (typeof iframeWindow.preview === 'function') {
        iframeWindow.preview();
      } else {
        const btn = iframeDoc.querySelector('button[onclick*="preview"]');
        if (btn) btn.click();
      }
    } else if (action === 'save') {
      const btn = iframeDoc.getElementById('uploadBtn');
      if (btn) {
        btn.click();
      } else {
        alert('Save button not found in this instrument form.');
      }
    } else if (action === 'print') {
      if (typeof iframeWindow.printBlankCertificate === 'function') {
        iframeWindow.printBlankCertificate();
      } else {
        const btn = iframeDoc.querySelector('button[onclick*="printBlankCertificate"]') || iframeDoc.querySelector('button[onclick*="print"]');
        if (btn) btn.click();
      }
    } else if (action === 'share') {
      if (typeof iframeWindow.sharePDF === 'function') {
        iframeWindow.sharePDF();
      } else {
        const btn = iframeDoc.querySelector('button[onclick*="sharePDF"]');
        if (btn) btn.click();
      }
    } else if (action === 'sticker') {
      if (typeof iframeWindow.generateInfoSticker === 'function') {
        iframeWindow.generateInfoSticker();
      } else {
        const btn = iframeDoc.querySelector('button[onclick*="generateInfoSticker"]');
        if (btn) btn.click();
      }
    } else if (action === 'downloadSticker') {
      if (typeof iframeWindow.downloadSticker === 'function') {
        iframeWindow.downloadSticker();
      } else {
        const btn = iframeDoc.getElementById('downloadStickerBtn');
        if (btn) btn.click();
      }
    }
  } catch (e) {
    if (window.SHREEJI_DEBUG) console.error(`Failed to trigger action "${action}" inside iframe ${iframeId}:`, e);
    alert('An error occurred while executing the action.');
  }
}

// â”€â”€ 6. Style and Sync Iframe DOM â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function initEmbeddedIframe(iframeId) {
  const iframe = document.getElementById(iframeId);
  if (!iframe) return;
  
  // Height observer
  const adjustHeight = () => {
    try {
      const doc = iframe.contentDocument || iframe.contentWindow.document;
      iframe.style.height = (doc.body.scrollHeight + 35) + 'px';
    } catch(e) {
      if (window.SHREEJI_DEBUG) console.warn('Iframe resizing blocked by security policy', e);
    }
  };
  
  try {
    const doc = iframe.contentDocument || iframe.contentWindow.document;
    const iframeWindow = iframe.contentWindow;
    
    // Inject Overriding CSS to hide header/sidebar/footer/h2.centered
    const style = doc.createElement('style');
    style.textContent = `
      .nav-sidebar, .nav-sidebar-toggle, footer, .back-button, .side-dock { display: none !important; }
      body { background: #ffffff !important; padding: 1.5rem !important; min-height: auto !important; }
      .page-wrapper, .container { margin: 0 !important; padding: 0 !important; max-width: 100% !important; box-shadow: none !important; background: transparent !important; }
      .form-card, .card { box-shadow: none !important; border: none !important; padding: 1rem 0 !important; }
      h2.centered { display: none !important; }
    `;
    doc.head.appendChild(style);
    
    // Override local functions inside iframe to use parent Loader
    if (iframeWindow.Loader) {
      iframeWindow.Loader.show = function(msg) { Loader.show(msg); };
      iframeWindow.Loader.success = function(msg) { Loader.success(msg); };
      iframeWindow.Loader.error = function(msg) { Loader.error(msg); };
      iframeWindow.Loader.hide = function() { Loader.hide(); };
    }
    iframeWindow.showLoader = function(msg) { Loader.show(msg); };
    iframeWindow.hideLoader = function() { Loader.hide(); };
    iframeWindow.showLoaderSuccess = function(msg) { Loader.success(msg); };

    // Hide repeated fields inside the iframe (Name of Party, Site Location, Calibration Date, Next Suggested Date)
    const fieldsToHide = ['partyName', 'partyname', 'siteLocation', 'calibrationDate', 'nextCalibrationDate'];
    fieldsToHide.forEach(id => {
      const el = doc.getElementById(id);
      if (el) {
        const parent = el.closest('.title_input_pair') || el.closest('.form-group') || el.closest('.form-row') || el.parentElement;
        if (parent) {
          parent.style.setProperty('display', 'none', 'important');
        }
      }
    });

    // Observe changes to the downloadStickerBtn's style attribute to toggle parent's download sticker button
    const dlBtn = doc.getElementById('downloadStickerBtn');
    const parentDlBtn = document.getElementById(`dl_sticker_btn_${iframeId}`);
    if (dlBtn && parentDlBtn) {
      const observer = new MutationObserver(() => {
        if (dlBtn.style.display !== 'none') {
          parentDlBtn.style.display = 'flex';
        } else {
          parentDlBtn.style.display = 'none';
        }
      });
      observer.observe(dlBtn, { attributes: true, attributeFilter: ['style'] });
    }
    
    // Push current parent values down immediately
    syncSingleIframe(iframe);
    
    // Ensure visually unique certificate number immediately
    if (iframeWindow.INSTRUMENT_SLUG) {
      const slug = iframeWindow.INSTRUMENT_SLUG;
      const certNumInput = doc.getElementById('certificateNumber');
      
      if (certNumInput) {
        // Record base number on very first load of this slug type
        if (!window.baseCertificateNumbers[slug] && certNumInput.value) {
            window.baseCertificateNumbers[slug] = certNumInput.value;
        }
        
        if (typeof window.getUniqueCertificateNumber === 'function') {
          const uniqueCertNo = window.getUniqueCertificateNumber(slug, certNumInput.value, iframeWindow);
          if (uniqueCertNo !== certNumInput.value) {
            certNumInput.value = uniqueCertNo;
            certNumInput.dispatchEvent(new Event('input', { bubbles: true }));
            certNumInput.dispatchEvent(new Event('change', { bubbles: true }));
          }
        }
      }
    }
    
    // Setup height listeners
    adjustHeight();
    setTimeout(adjustHeight, 500);
    if (typeof updateBatchActionsLock === 'function') {
      updateBatchActionsLock();
    }
    
    // Listen to changes in size dynamically
    if (window.ResizeObserver) {
      const observer = new ResizeObserver(() => adjustHeight());
      observer.observe(doc.body);
    } else {
      setInterval(adjustHeight, 2000);
    }
  } catch(e) {
    if (window.SHREEJI_DEBUG) console.error('Cannot style or configure child iframe:', e);
  }
}

// â”€â”€ 7. Push Company Details to Child Iframes â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function syncAllIframes() {
  const companyName = nameInput.value;
  const siteLocation = locInput.value;
  const calibDate = document.getElementById('parentCalibrationDate').value;
  const nextDate = document.getElementById('parentNextCalibrationDate').value;
  
  document.querySelectorAll('.instrument-iframe').forEach(iframe => {
    syncSingleIframe(iframe, companyName, siteLocation, calibDate, nextDate);
  });
}

function syncSingleIframe(iframe, companyName, siteLocation, calibDate, nextDate) {
  try {
    const doc = iframe.contentDocument || iframe.contentWindow.document;
    const nameVal = companyName !== undefined ? companyName : nameInput.value;
    const locVal = siteLocation !== undefined ? siteLocation : locInput.value;
    const calibVal = calibDate !== undefined ? calibDate : document.getElementById('parentCalibrationDate').value;
    const nextVal = nextDate !== undefined ? nextDate : document.getElementById('parentNextCalibrationDate').value;
    
    const nameField = doc.getElementById('partyName') || doc.getElementById('partyname');
    const locField = doc.getElementById('siteLocation');
    const calibField = doc.getElementById('calibrationDate');
    const nextField = doc.getElementById('nextCalibrationDate');
    
    if (nameField) {
      nameField.value = nameVal;
      nameField.dispatchEvent(new Event('input', { bubbles: true }));
      nameField.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (locField) {
      locField.value = locVal;
      locField.dispatchEvent(new Event('input', { bubbles: true }));
      locField.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (calibField) {
      calibField.value = calibVal;
      calibField.dispatchEvent(new Event('input', { bubbles: true }));
      calibField.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (nextField) {
      nextField.value = nextVal;
      nextField.dispatchEvent(new Event('input', { bubbles: true }));
      nextField.dispatchEvent(new Event('change', { bubbles: true }));
    }
  } catch(e) {
    if (window.SHREEJI_DEBUG) console.warn('Sync failed for iframe:', e);
  }
}

// Initialize inputs globally so they are available to all functions
const nameInput = document.getElementById('parentCompanyName');
const locInput = document.getElementById('parentSiteLocation');
const parentCalibDateInput = document.getElementById('parentCalibrationDate');
const parentNextDateInput = document.getElementById('parentNextCalibrationDate');
let activeIframeId = 0;

function calculateParentNextDate() {
  if (parentCalibDateInput && parentCalibDateInput.value && parentNextDateInput) {
    let dateStr = parentCalibDateInput.value;
    
    // Fallback if browser doesn't support type="date" and user typed DD/MM/YYYY
    if (dateStr.includes('/')) {
      const parts = dateStr.split('/');
      if (parts.length === 3) {
        // Assume DD/MM/YYYY
        dateStr = `${parts[2]}-${parts[1]}-${parts[0]}`;
      }
    }
    
    const date = new Date(dateStr);
    if (!isNaN(date.getTime())) {
      date.setFullYear(date.getFullYear() + 1);
      date.setDate(date.getDate() - 1);
      
      // Keep it in local time to avoid UTC timezone shifts when formatting
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      
      parentNextDateInput.value = `${year}-${month}-${day}`;
      syncAllIframes();
    }
  }
}

if (parentCalibDateInput) {
  // Always default to today on fresh load (ignores browser cache)
  document.addEventListener('DOMContentLoaded', () => {
    const today = new Date();
    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    
    parentCalibDateInput.value = `${year}-${month}-${day}`;
    calculateParentNextDate();
  });
  
  // Also calculate immediately just in case
  calculateParentNextDate();
  
  parentCalibDateInput.addEventListener('input', () => {
    calculateParentNextDate();
    syncAllIframes();
  });
  parentCalibDateInput.addEventListener('change', () => {
    calculateParentNextDate();
    syncAllIframes();
  });
}

if (parentNextDateInput) {
  parentNextDateInput.addEventListener('change', syncAllIframes);
}

// Event listeners to force uppercase on Company/Site inputs and sync details on keypress
function forceParentInputUppercase(el) {
  if (!el || typeof el.value !== 'string') return;
  const upper = el.value.toUpperCase();
  if (el.value !== upper) {
    const start = el.selectionStart;
    const end = el.selectionEnd;
    el.value = upper;
    if (typeof start === 'number' && typeof end === 'number') {
      try { el.setSelectionRange(start, end); } catch (e) {}
    }
  }
}

if (nameInput) {
  nameInput.style.textTransform = 'uppercase';
  nameInput.addEventListener('input', () => { forceParentInputUppercase(nameInput); syncAllIframes(); });
  nameInput.addEventListener('change', () => { forceParentInputUppercase(nameInput); syncAllIframes(); });
}
if (locInput) {
  locInput.style.textTransform = 'uppercase';
  locInput.addEventListener('input', () => { forceParentInputUppercase(locInput); syncAllIframes(); });
  locInput.addEventListener('change', () => { forceParentInputUppercase(locInput); syncAllIframes(); });
}

// --- Batch actions lock logic ---
function checkAllCertificatesSaved() {
  const iframes = document.querySelectorAll('.instrument-iframe');
  if (iframes.length === 0) return false;
  for (let i = 0; i < iframes.length; i++) {
    const iframe = iframes[i];
    const iframeWindow = iframe.contentWindow;
    if (!iframeWindow || typeof iframeWindow.isPdfSaved !== 'function' || !iframeWindow.isPdfSaved()) {
      return false;
    }
  }
  return true;
}

function updateBatchActionsLock() {
  const allSaved = checkAllCertificatesSaved();
  const buttonsToLock = document.querySelectorAll(
    '#globalActionsBar .btn-preview-all, #globalActionsBar .btn-print-all'
  );
  
  buttonsToLock.forEach(btn => {
    btn.disabled = !allSaved;
    if (!allSaved) {
      btn.style.opacity = '0.6';
      btn.style.cursor = 'not-allowed';
      btn.title = 'Save all certificates first to enable this action';
    } else {
      btn.style.opacity = '1';
      btn.style.cursor = 'pointer';
      btn.title = '';
    }
  });
}

window.notifyIframeChange = function() {
  updateBatchActionsLock();
};

document.addEventListener('DOMContentLoaded', () => {
  updateGlobalActionsState();
  updateBatchActionsLock();

  // Bottom Select & Add button scroll helper
  const btnBottomSelectInstrument = document.getElementById('btnBottomSelectInstrument');
  if (btnBottomSelectInstrument) {
    btnBottomSelectInstrument.addEventListener('click', () => {
      const selector = document.getElementById('inlineInstrumentSelector');
      if (selector) {
        selector.style.display = 'block';
        selector.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (instrumentSelectorSearchEl) {
          setTimeout(() => instrumentSelectorSearchEl.focus(), 120);
        }
      } else {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }
    });
  }

  // Back to Top button scroll visibility toggle and scroll handler
  const btnBackToTop = document.getElementById('btnBackToTop');
  if (btnBackToTop) {
    window.addEventListener('scroll', () => {
      if (window.scrollY > 300) {
        btnBackToTop.style.display = 'flex';
      } else {
        btnBackToTop.style.display = 'none';
      }
    });
    btnBackToTop.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }
});
</script>

<!-- Floating Back to Top Button -->
<button id="btnBackToTop" class="back-to-top-btn" type="button" title="Back to Top">
  <i class="fas fa-chevron-up"></i>
</button>

<script src="<?= APP_URL ?>/assets/js/pdf-lib.min.js"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
