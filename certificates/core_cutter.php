<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();

$pageTitle  = 'Core Cutter Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'core_cutter' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">CORE CUTTER  CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required>
      </div>
      <div class="date">
          <div class="title_input_pair">
              <label for="calibrationDate">Date of Calibration:</label>
              <input type="date" id="calibrationDate"  onchange="calculateNextDate()" required>
          </div>
          <div class="title_input_pair">
              <label for="nextCalibrationDate">Next Suggested Date:</label>
              <input type="date" id="nextCalibrationDate" required>
          </div>
      </div>
      <div class="title_input_pair">
        <label for="partyName">Company Name:</label>
        <input type="text" id="partyName" required>
      </div> 
      <div class="title_input_pair">
        <label for="quantity">Quantity:</label>
        <input type="number" id="quantity" value="1" min="1" required>
      </div>
      <div class="title_input_pair">
        <label for="serialNo">Serial No:</label>
        <div style="display: flex; flex-direction: column; gap: 4px; width: 100%;">
          <input type="text" id="serialNo" required>
          <div style="display: flex; align-items: center; gap: 6px; margin-top: 2px;">
            <input type="checkbox" id="useCertNoAsSerial" style="width: auto; margin: 0; cursor: pointer;" onchange="toggleCertNoAsSerial()" checked>
            <label for="useCertNoAsSerial" style="font-weight: normal; font-size: 12px; cursor: pointer; display: inline; margin: 0; user-select: none;">Use Certificate No. as Serial No.</label>
          </div>
        </div>
      </div>
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>
      <div class="unsaved-reminder" id="unsavedReminder">
        <span>⚠️ Please save your certificate before leaving this page.</span>
      </div>
      <div class="sticker-section">
        <div class="sticker-preview-container">
          <h3 style="color: #00796b; margin-top: 0;">Info Sticker Preview</h3>
          <iframe id="stickerPreviewFrame"></iframe>
        </div>
      </div>
    </form>
  </div>

<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'core_cutter';

    function incrementCertificateNumber(baseCertNo, increment) {
      if (!baseCertNo || increment === 0) return baseCertNo;
      let val = baseCertNo;
      for (let i = 0; i < increment; i++) {
        const match = val.match(/^(.*?)(\d+)$/);
        if (match) {
          const prefix = match[1];
          const numStr = match[2];
          const nextNum = parseInt(numStr, 10) + 1;
          const paddedNum = String(nextNum).padStart(numStr.length, '0');
          val = prefix + paddedNum;
        } else {
          break;
        }
      }
      return val;
    }

    function toggleCertNoAsSerial() {
      const useCertCheck = document.getElementById("useCertNoAsSerial");
      const certNumInput = document.getElementById("certificateNumber");
      const serialNoInput = document.getElementById("serialNo");
      
      if (!useCertCheck || !serialNoInput) return;
      
      if (useCertCheck.checked) {
        if (certNumInput) {
          serialNoInput.value = certNumInput.value;
        }
        serialNoInput.readOnly = true;
        serialNoInput.style.backgroundColor = "#e2e8f0";
      } else {
        serialNoInput.readOnly = false;
        serialNoInput.style.backgroundColor = "";
      }
    }

    document.addEventListener("DOMContentLoaded", function() {
      const certNumInput = document.getElementById("certificateNumber");
      if (certNumInput) {
        certNumInput.addEventListener("input", function() {
          const useCertCheck = document.getElementById("useCertNoAsSerial");
          if (useCertCheck && useCertCheck.checked) toggleCertNoAsSerial();
        });
        certNumInput.addEventListener("change", function() {
          const useCertCheck = document.getElementById("useCertNoAsSerial");
          if (useCertCheck && useCertCheck.checked) toggleCertNoAsSerial();
        });
      }
    });
  </script>
  <script>
    window.stickerPdfBlob = null;
      
    // Function to fetch form details
    window.getFormDetails = function() {
      const useCertCheck = document.getElementById("useCertNoAsSerial");
      const certNo = document.getElementById("certificateNumber").value;
      const serialNoVal = document.getElementById("serialNo") ? document.getElementById("serialNo").value : "";

      return {
        certificateNumber: certNo,
        calibrationDate: document.getElementById("calibrationDate").value.split("-").reverse().join("/"),
        siteLocation: document.getElementById("siteLocation").value,
        partyName: document.getElementById("partyName").value,
        quantity: document.getElementById("quantity") ? (parseInt(document.getElementById("quantity").value) || 1) : 1,
        serialNo: (useCertCheck && useCertCheck.checked) ? certNo : serialNoVal,
        useCertNoAsSerial: useCertCheck ? useCertCheck.checked : false,
        nextCalibrationDate: document.getElementById("nextCalibrationDate").value.split("-").reverse().join("/"),
      };
    }

window.addCertificateDetails = function(doc, details)
{
  details = details || {};
  let qty = parseInt(details.quantity);
  if (isNaN(qty) || qty <= 0) qty = 1;

  doc.certificatePageNumbers = [];
  for (let page = 0; page < qty; page++) {
    if (page > 0) doc.addPage();

    const pageCertNo = incrementPrintedCertificateNumber(details.certificateNumber || "", page);
    doc.certificatePageNumbers.push(pageCertNo);
    let pageSerialNo = details.useCertNoAsSerial ? pageCertNo : incrementCertificateNumber(details.serialNo || "", page);

    let Yalign = 50;
    doc.setFont("helvetica", "bold");
    doc.setFontSize(25);
    doc.text("CALIBRATION CERTIFICATE", doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });
    doc.setFontSize(12);
    doc.text(window.PDF_COMPANY_NAME + ": Calibration laboratory certifies that the instrument has been inspected,", 12, Yalign+=10);
    doc.text("tested,and calibrated in accordance with documented procedures using measuring and test", 12, Yalign+=7);
    doc.text("equipment traceable to international standards.", 12, Yalign+=7);
    doc.setFontSize(15);
    
    // Certificate Details
    doc.text(`DATE: ${details.calibrationDate}`, 140, Yalign+=12);
    doc.text(`REF NO                         :     ${pageCertNo}`, 14, Yalign);
    
    // --- Party Name with wrapping (only value, not prefix) ---
    const partyNamePrefix = "NAME OF PARTY         :     ";
    const prefixWidth = doc.getTextWidth(partyNamePrefix);
    const maxWidth = 180 - prefixWidth;
    const partyNameLines = doc.splitTextToSize(details.partyName, maxWidth);
    
    doc.text(partyNamePrefix + (partyNameLines[0] || ""), 14, Yalign += 11);
    for (let i = 1; i < partyNameLines.length; i++) {
      doc.text(partyNameLines[i], 14 + prefixWidth, Yalign += 6);
    }
    doc.text(`EQUIPMENT NAME      :     CORE CUTTER AS PER IS : 2720 (PART 29)`, 14, Yalign+=11);
    doc.text(`SIZE                               :     130MM X 100MM`, 14, Yalign+=11);
    doc.text(`SERIAL NO                   :     ${pageSerialNo}`, 14, Yalign+=11);
    
    // --- Site Location with wrapping (only value, not prefix) ---
    const siteLocPrefix = "SITE LOCATION           :     ";
    const siteLocPrefixWidth = doc.getTextWidth(siteLocPrefix);
    const siteLocMaxWidth = 180 - siteLocPrefixWidth;
    const siteLocLines = doc.splitTextToSize(details.siteLocation, siteLocMaxWidth);
    
    doc.text(siteLocPrefix + (siteLocLines[0] || ""), 14, Yalign += 11);
    for (let i = 1; i < siteLocLines.length; i++) {
      doc.text(siteLocLines[i], 14 + siteLocPrefixWidth, Yalign += 6);
    }

    doc.text(`NEXT DUE DATE          :     ${details.nextCalibrationDate}`, 14, Yalign+=11);
    doc.text(`CALIBRATED BY          :     YOGESH B JOSHI`, 14, Yalign += 11);

    // Calibration Observation & Tolerance Table (120MM X 100MM as per IS 2720 Part 29)
    doc.autoTable({
      startY: Yalign + 6,
      margin: { left: 14, right: 14 },
      head: [[
        'Sr.',
        'Parameter',
        'Nominal Value',
        'Tolerance (IS 2720-29)',
        'Observed Value',
        'Status'
      ]],
      body: [
        ['1', 'Internal Diameter (d)', '100.00 mm', '±0.25 mm (99.75 - 100.25)', '100.00 mm', 'Within Limit'],
        ['2', 'Effective Internal Height (h)', '130.00 mm', '±0.25 mm (129.75 - 130.25)', '130.00 mm', 'Within Limit'],
        ['3', 'Wall Thickness', '3.00 mm', '±0.25 mm (2.75 - 3.25)', '3.00 mm', 'Within Limit'],
        ['4', 'Cutting Edge', 'Bevelled sharp edge', 'Visual / Functional', 'Sharp & Uniform', 'Satisfactory'],
        ['5', 'Calculated Volume (V = pi*d^2*h/4)', '1021.02 cm³ (cc)', 'Derived from d & h', '1021.02 cm³', 'Complies']
      ],
      theme: 'grid',
      styles: {
        font: 'helvetica',
        fontSize: 8,
        cellPadding: 1.6,
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.2
      },
      headStyles: {
        fillColor: false,
        textColor: [0, 0, 0],
        fontStyle: 'bold'
      },
      columnStyles: {
        0: { halign: 'center', cellWidth: 10 },
        5: { halign: 'center', cellWidth: 22 }
      }
    });

    const tableEndY = doc.autoTable.previous ? doc.autoTable.previous.finalY : (Yalign + 45);
    doc.setFontSize(9);
    doc.text(`• REMARKS: This certificate is valid for 12 months from the date of calibration.`, 14, tableEndY + 7);
    doc.text(`• This certificate refers to the value obtained at the time of calibration.`, 14, tableEndY + 11.5);
    
    doc.setFont("helvetica", "bold");
    doc.setFontSize(10.5);
    doc.text("FOR, " + (window.PDF_COMPANY_NAME || "SHREEJI INSTRUMENTS"), 150, 236);
    doc.text("PROPRIETOR", 170, 254);
  }
}
  
      window.stickerPdfBlob = null;
      async function generateInfoSticker() {
        const { jsPDF } = window.jspdf;
        const width = 60 * 2.83465;
        const height = 30 * 2.83465;
        const doc = new jsPDF({
          orientation: "landscape",
          unit: "pt",
          format: [width, height]
        });
        const details = (typeof safeGetFormDetails === 'function') ? safeGetFormDetails() : getFormDetails();
        const primaryBlue = [19, 52, 165];
        const accentRed = [228, 34, 21];
        doc.setDrawColor(...primaryBlue);
        doc.setLineWidth(3);
        doc.rect(0, 0, width, height);

        const logoImg = new Image();
        logoImg.src = "../assets/images/logo.png";
        await new Promise(resolve => { logoImg.onload = resolve; logoImg.onerror = resolve; });
        if (logoImg.width) {
          doc.addImage(logoImg, "PNG", 8, 4, 12, 16);
        }

        doc.setFont("times", "bold");
        doc.setFontSize(13);
        doc.setTextColor(...accentRed);
        doc.text(window.PDF_COMPANY_NAME, 30, 13);

        doc.setFont("times", "normal");
        doc.setFontSize(6);
        doc.setTextColor(...primaryBlue);
        doc.text("SALES • SERVICE • REPAIRING • CALIBRATIONS", 30, 20, { align: "left" });

        const tableLeft = 15;
        const tableTop = 24;
        const tableWidth = width - 30;
        const rowHeight = 13;
        const labelWidth = tableWidth * 0.4;
        const tableData = [
          { label: "SERIAL NO.", value: details.serialNo || details.certificateNumber || "N/A" },
          { label: "MODEL", value: details.equipmentType || details.modelNo || "N/A" },
          { label: "CALIB. DATE", value: details.calibrationDate || "N/A" },
          { label: "NEXT DATE", value: details.nextCalibrationDate || "N/A" },
        ];

        doc.setDrawColor(0, 0, 0);
        doc.setLineWidth(1);
        doc.rect(tableLeft, tableTop, tableWidth, rowHeight * tableData.length);
        tableData.forEach((row, index) => {
          const rowY = tableTop + (index * rowHeight);
          if (index > 0) doc.line(tableLeft, rowY, tableLeft + tableWidth, rowY);
          doc.line(tableLeft + labelWidth, rowY, tableLeft + labelWidth, rowY + rowHeight);
          doc.setFillColor(255, 255, 255);
          doc.rect(tableLeft, rowY, labelWidth, rowHeight, 'F');
          const labelY = rowY + rowHeight / 2 + 1;
          const valueY = rowY + rowHeight / 2 + 1;
          doc.setFont("times", "bold");
          doc.setFontSize(4.5);
          doc.setTextColor(...primaryBlue);
          doc.text(row.label, tableLeft + 4, labelY, { baseline: 'middle' });
          doc.setFont("times", "normal");
          doc.setFontSize(4.5);
          doc.setTextColor(0, 0, 0);
          doc.text(String(row.value), tableLeft + labelWidth + 5, valueY, { baseline: 'middle' });
        });

        window.stickerPdfBlob = doc.output('blob');
        const pdfURL = URL.createObjectURL(stickerPdfBlob);
        const frame = document.getElementById("stickerPreviewFrame");
        if (frame) {
          frame.src = pdfURL;
          frame.style.display = "block";
          frame.scrollIntoView({ behavior: 'smooth' });
        }
        const dockDownloadBtn = document.querySelector('.side-dock #downloadStickerBtn');
        if (dockDownloadBtn) dockDownloadBtn.style.display = "block";
      }

      async function downloadSticker() {
        if (!window.stickerPdfBlob) {
          alert('Please generate the sticker first!');
          return;
        }
        const details = (typeof safeGetFormDetails === 'function') ? safeGetFormDetails() : getFormDetails();
        const fileName = `${details.saveentry || 'sticker'}_sticker.pdf`;
        await savePDFWithLocation(window.stickerPdfBlob, fileName);
      }

    window.generateInfoSticker = generateInfoSticker;
    window.downloadSticker = downloadSticker;
</script>


<?php include __DIR__ . '/../includes/footer.php'; ?>
