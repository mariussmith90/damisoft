<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Include database connection
include 'includes/db_connect.php';

// Include settings
include_once 'includes/load_settings.php';

// Include FPDF library
require('fpdf/fpdf.php');

// Check if worksheet ID is provided
if (!isset($_GET['id'])) {
    header("Location: worksheets.php");
    exit();
}

$worksheet_id = $_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Get worksheet details
$stmt = $conn->prepare("SELECT w.*, c.name as client_name, c.phone as client_phone, 
                       c.email as client_email, c.address as client_address,
                       u.first_name, u.last_name 
                       FROM worksheets w 
                       JOIN clients c ON w.client_id = c.id 
                       JOIN users u ON w.responsible_id = u.id 
                       WHERE w.id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: worksheets.php");
    exit();
}

$worksheet = $result->fetch_assoc();

// Check if operator has access to this worksheet
if ($user_role === 'operator' && $worksheet['responsible_id'] != $user_id) {
    header("Location: worksheets.php");
    exit();
}

// Get worksheet products
$stmt = $conn->prepare("SELECT * FROM worksheet_products WHERE worksheet_id = ?");
$stmt->bind_param("i", $worksheet_id);
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);

// Get worksheet prefix from settings
$worksheet_prefix = $app_settings['worksheet_prefix'] ?? '';
$worksheet_display_id = !empty($worksheet_prefix) ? $worksheet_prefix . $worksheet_id : '#' . $worksheet_id;

// Log activity
$action = "a generat PDF pentru fișa de lucru #$worksheet_id";
$stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
$stmt->bind_param("is", $user_id, $action);
$stmt->execute();

// Define company constants if not already defined
if (!defined('COMPANY_NAME')) define('COMPANY_NAME', $app_settings['company_name'] ?? 'Damis Media');
if (!defined('COMPANY_ADDRESS')) define('COMPANY_ADDRESS', $app_settings['company_address'] ?? 'Fără adresă');
if (!defined('COMPANY_PHONE')) define('COMPANY_PHONE', $app_settings['company_phone'] ?? '0748984455');
if (!defined('COMPANY_EMAIL')) define('COMPANY_EMAIL', $app_settings['company_email'] ?? 'office@damismedia.ro');
if (!defined('COMPANY_CUI')) define('COMPANY_CUI', $app_settings['company_cui'] ?? '50181663');
if (!defined('COMPANY_REG_NO')) define('COMPANY_REG_NO', $app_settings['company_reg_no'] ?? 'J12/123/2020');

// Adăugăm o funcție pentru înlocuirea diacriticelor
function removeDiacritics($string) {
    $replacements = [
        'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ț' => 't',
        'Ă' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ț' => 'T',
        'ş' => 's', 'ţ' => 't', 'Ş' => 'S', 'Ţ' => 'T'
    ];
    return str_replace(array_keys($replacements), array_values($replacements), $string);
}

// Aplicăm funcția la toate textele care vor fi afișate în PDF
$worksheet_display_id = !empty($worksheet_prefix) ? $worksheet_prefix . $worksheet_id : '#' . $worksheet_id;
$company_name = removeDiacritics(COMPANY_NAME);
$company_address = removeDiacritics(COMPANY_ADDRESS);
$company_phone = removeDiacritics(COMPANY_PHONE);
$company_email = removeDiacritics(COMPANY_EMAIL);
$company_cui = removeDiacritics(COMPANY_CUI);
$company_reg_no = removeDiacritics(COMPANY_REG_NO);
$client_name = removeDiacritics($worksheet['client_name']);
$client_phone = removeDiacritics($worksheet['client_phone']);
$client_email = removeDiacritics($worksheet['client_email'] ?? '');
$client_address = removeDiacritics($worksheet['client_address'] ?? '');
$responsible_name = removeDiacritics($worksheet['first_name'] . ' ' . $worksheet['last_name']);
$worksheet_description = removeDiacritics($worksheet['description']);
$worksheet_footer_text = removeDiacritics($app_settings['worksheet_footer_text'] ?? '');

// Create custom PDF class with header and footer
class WorksheetPDF extends FPDF
{
   protected $worksheet_id;
   protected $company_name;
   protected $company_address;
   protected $company_phone;
   protected $company_email;
   protected $company_cui;
   protected $company_reg_no;
   protected $worksheet_footer_text;
   
   function __construct($orientation='P', $unit='mm', $size='A4', $worksheet_id, $company_name, $company_address, $company_phone, $company_email, $company_cui, $company_reg_no, $worksheet_footer_text)
   {
       parent::__construct($orientation, $unit, $size);
       $this->worksheet_id = $worksheet_id;
       $this->company_name = $company_name;
       $this->company_address = $company_address;
       $this->company_phone = $company_phone;
       $this->company_email = $company_email;
       $this->company_cui = $company_cui;
       $this->company_reg_no = $company_reg_no;
       $this->worksheet_footer_text = $worksheet_footer_text;
   }
   
   // Page footer
   function Footer()
   {
       // Position at 15 mm from bottom
       $this->SetY(-25);
       
       // Footer text
       if (!empty($this->worksheet_footer_text)) {
           $this->SetFont('Arial', 'I', 8);
           $this->MultiCell(0, 4, $this->worksheet_footer_text, 0, 'C');
           $this->Ln(2);
       }
       
       // Page number and generation date
       $this->SetFont('Arial', 'I', 8);
       $this->Cell(0, 5, 'Pagina ' . $this->PageNo() . '/{nb}', 0, 0, 'L');
       $this->Cell(0, 5, 'Document generat la: ' . date('d.m.Y H:i'), 0, 0, 'R');
       $this->Ln();
       $this->Cell(0, 5, '© ' . date('Y') . ' ' . $this->company_name . ' - Toate drepturile rezervate', 0, 0, 'C');
   }
   
   // Calculate the number of lines a MultiCell of width w will take
   function NbLines($w, $txt)
   {
       // Computes the number of lines a MultiCell of width w will take
       $cw = &$this->CurrentFont['cw'];
       if($w==0)
           $w = $this->w-$this->rMargin-$this->x;
       $wmax = ($w-2*$this->cMargin)*1000/$this->FontSize;
       $s = str_replace("\r",'',$txt);
       $nb = strlen($s);
       if($nb>0 && $s[$nb-1]=="\n")
           $nb--;
       $sep = -1;
       $i = 0;
       $j = 0;
       $l = 0;
       $nl = 1;
       while($i<$nb)
       {
           $c = $s[$i];
           if($c=="\n")
           {
               $i++;
               $sep = -1;
               $j = $i;
               $l = 0;
               $nl++;
               continue;
           }
           if($c==' ')
               $sep = $i;
           $l += $cw[$c];
           if($l>$wmax)
           {
               if($sep==-1)
               {
                   if($i==$j)
                       $i++;
               }
               else
                   $i = $sep+1;
               $sep = -1;
               $j = $i;
               $l = 0;
               $nl++;
           }
           else
               $i++;
       }
       return $nl;
   }
   
   // Check if we need a page break
   function NeedPageBreak($h)
   {
       return ($this->GetY() + $h > $this->GetPageHeight() - 30);
   }
}

// Initialize PDF
$pdf = new WorksheetPDF('P', 'mm', 'A4', $worksheet_display_id, $company_name, $company_address, $company_phone, $company_email, $company_cui, $company_reg_no, $worksheet_footer_text);
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetAutoPageBreak(true, 30);

// Set font
$pdf->SetFont('Arial', '', 10);

// Company details (left side)
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(100, 6, $company_name, 0, 1);
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(100, 5, $company_address, 0, 1);
$pdf->Cell(100, 5, 'Tel: ' . $company_phone, 0, 1);
$pdf->Cell(100, 5, 'Email: ' . $company_email, 0, 1);
if (!empty($company_cui) || !empty($company_reg_no)) {
    $pdf->Cell(100, 5, 'CUI: ' . $company_cui . ' | Reg. Com.: ' . $company_reg_no, 0, 1);
}

// Reset Y position for client details (right side)
$pdf->SetXY(120, 10); // Poziționăm mai în dreapta sus

// Client details (right side)
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(80, 6, 'Client:', 0, 1);
$pdf->SetFont('Arial', '', 10);
$pdf->SetX(120);
$pdf->Cell(80, 5, $client_name, 0, 1);
$pdf->SetX(120);
$pdf->Cell(80, 5, 'Tel: ' . $client_phone, 0, 1);
if (!empty($client_email)) {
    $pdf->SetX(120);
    $pdf->Cell(80, 5, 'Email: ' . $client_email, 0, 1);
}
if (!empty($client_address)) {
    $pdf->SetX(120);
    $pdf->Cell(80, 5, 'Adresa: ' . $client_address, 0, 1);
}

// Add some space
$pdf->Ln(10);

// Title
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'FISA DE LUCRU ' . $worksheet_display_id, 0, 1, 'C');

// Responsible
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(0, 6, 'Responsabil: ' . $responsible_name, 0, 1, 'C');

// Date
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(0, 6, 'Data: ' . date('d.m.Y', strtotime($worksheet['created_at'])), 0, 1, 'C');

// Status
$status_text = $worksheet['status'] === 'new' ? 'Noua' : 
              ($worksheet['status'] === 'in_progress' ? 'In lucru' : 'Finalizata');
$pdf->Cell(0, 6, 'Status: ' . $status_text, 0, 1, 'C');

// Add some space
$pdf->Ln(5);

// Description
if (!empty($worksheet_description)) {
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->Cell(0, 6, 'Descriere:', 0, 1);
    $pdf->SetFont('Arial', '', 10);
    $pdf->MultiCell(0, 5, $worksheet_description, 0, 'L');
    $pdf->Ln(5);
}

// Products table
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(0, 6, 'Produse:', 0, 1);
$pdf->Ln(2);

// Table header
$pdf->SetFillColor(230, 230, 230);
$pdf->SetFont('Arial', 'B', 10);

// Definim lățimile coloanelor
$col1Width = 60; // Denumire Produs
$col2Width = 70; // Descriere
$col3Width = 30; // Pret
$col4Width = 30; // Observatii

$pdf->Cell($col1Width, 7, 'Denumire Produs', 1, 0, 'C', true);
$pdf->Cell($col2Width, 7, 'Descriere', 1, 0, 'C', true);
$pdf->Cell($col3Width, 7, 'Pret', 1, 0, 'C', true);
$pdf->Cell($col4Width, 7, 'Observatii', 1, 1, 'C', true);

// Table content
$pdf->SetFont('Arial', '', 9);
$total = 0;

if (count($products) > 0) {
    foreach ($products as $product) {
        // Înlocuim diacriticele în numele și descrierea produsului
        $product_name = removeDiacritics($product['name']);
        $product_description = removeDiacritics($product['description']);
        
        // Calculăm înălțimea necesară pentru fiecare celulă
        $nameLines = $pdf->NbLines($col1Width, $product_name);
        $descLines = $pdf->NbLines($col2Width, $product_description);
        
        // Determinăm înălțimea maximă necesară
        $maxLines = max($nameLines, $descLines);
        $lineHeight = 5; // înălțimea unei linii
        $cellHeight = $maxLines * $lineHeight;
        
        // Verificăm dacă avem nevoie de o pagină nouă
        if ($pdf->NeedPageBreak($cellHeight)) {
            $pdf->AddPage();
        }
        
        // Salvăm poziția curentă
        $startX = $pdf->GetX();
        $startY = $pdf->GetY();
        
        // Desenăm celula pentru numele produsului
        $pdf->SetXY($startX, $startY);
        $pdf->MultiCell($col1Width, $lineHeight, $product_name, 1, 'L');
        
        // Desenăm celula pentru descriere
        $pdf->SetXY($startX + $col1Width, $startY);
        $pdf->MultiCell($col2Width, $lineHeight, $product_description, 1, 'L');
        
        // Calculăm prețul
        $price_text = number_format($product['price'], 2, ',', '.') . ' RON x ' . $product['quantity'];
        
        // Desenăm celulele pentru preț și observații
        $pdf->SetXY($startX + $col1Width + $col2Width, $startY);
        $pdf->Cell($col3Width, $cellHeight, $price_text, 1, 0, 'R');
        $pdf->Cell($col4Width, $cellHeight, '', 1, 0, 'L'); // Empty observations column
        
        // Actualizăm poziția Y pentru următoarea linie
        $pdf->SetY($startY + $cellHeight);
        
        $total += $product['price'] * $product['quantity'];
    }
} else {
    $pdf->Cell($col1Width + $col2Width + $col3Width + $col4Width, 7, 'Nu exista produse adaugate pentru aceasta fisa de lucru.', 1, 1, 'C');
}

// Total
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell($col1Width + $col2Width, 7, 'Total:', 1, 0, 'R');
$pdf->Cell($col3Width + $col4Width, 7, number_format($total, 2, ',', '.') . ' RON', 1, 1, 'R');

// Add some space
$pdf->Ln(15);

// Signature areas - only one line for responsible and verification
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(95, 6, 'Semnatura Responsabil:', 0, 0, 'L');
$pdf->Cell(95, 6, 'Verificat:', 0, 1, 'L');

// Signature lines
$pdf->Cell(95, 15, '', 'B', 0, 'C');
$pdf->Cell(95, 15, '', 'B', 1, 'C'); // Added bottom border for verification signature

// Output PDF
$pdf_filename = 'Fisa_Lucru_' . $worksheet_id . '_' . date('Ymd') . '.pdf';
$pdf->Output('D', $pdf_filename);
?>
