<?php
// Start session
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
   header("Location: login.php");
   exit();
}

// Check if user has permission (only admin and user roles)
if ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'user') {
   header("Location: index.php");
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

// Check if worksheet is completed
if ($worksheet['status'] !== 'completed') {
   // Redirect with error message
   header("Location: view_worksheet.php?id=$worksheet_id&error=not_completed");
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
$action = "a generat raport de productie pentru fisa de lucru #$worksheet_id";
$stmt = $conn->prepare("INSERT INTO activity_log (user_id, action) VALUES (?, ?)");
$stmt->bind_param("is", $user_id, $action);
$stmt->execute();

// Function to remove diacritics
function removeDiacritics($string) {
   $replacements = [
       'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ț' => 't',
       'Ă' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ț' => 'T',
       'ş' => 's', 'ţ' => 't', 'Ş' => 'S', 'Ţ' => 'T'
   ];
   return str_replace(array_keys($replacements), array_values($replacements), $string);
}

// Apply function to all texts that will be displayed in PDF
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
class ProductionReportPDF extends FPDF
{
  protected $worksheet_id;
  protected $company_name;
  protected $company_address;
  protected $company_phone;
  protected $company_email;
  protected $company_cui;
  protected $company_reg_no;
  protected $worksheet_footer_text;
  
  function __construct($orientation='L', $unit='mm', $size='A4', $worksheet_id, $company_name, $company_address, $company_phone, $company_email, $company_cui, $company_reg_no, $worksheet_footer_text)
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
      $this->SetY(-15);
      
      // Footer text
      if (!empty($this->worksheet_footer_text)) {
          $this->SetFont('Arial', 'I', 8);
          $this->MultiCell(0, 4, $this->worksheet_footer_text, 0, 'C');
      }
      
      // Page number and generation date
      $this->SetFont('Arial', 'I', 8);
      $this->Cell(0, 5, 'Pagina ' . $this->PageNo() . '/{nb}', 0, 0, 'L');
      $this->Cell(0, 5, 'Document generat la: ' . date('d.m.Y H:i'), 0, 0, 'R');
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
}

// Initialize PDF in Landscape mode
$pdf = new ProductionReportPDF('L', 'mm', 'A4', $worksheet_display_id, $company_name, $company_address, $company_phone, $company_email, $company_cui, $company_reg_no, $worksheet_footer_text);
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetAutoPageBreak(true, 20);

// Set font
$pdf->SetFont('Arial', '', 10);

// Company details (left side)
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(140, 6, $company_name, 0, 1);
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(140, 5, $company_address, 0, 1);
$pdf->Cell(140, 5, 'Tel: ' . $company_phone, 0, 1);
$pdf->Cell(140, 5, 'Email: ' . $company_email, 0, 1);
if (!empty($company_cui) || !empty($company_reg_no)) {
   $pdf->Cell(140, 5, 'CUI: ' . $company_cui . ' | Reg. Com.: ' . $company_reg_no, 0, 1);
}

// Reset Y position for client details (right side)
$pdf->SetXY(180, 10);

// Client details (right side)
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(100, 6, 'Client:', 0, 1);
$pdf->SetFont('Arial', '', 10);
$pdf->SetX(180);
$pdf->Cell(100, 5, $client_name, 0, 1);
$pdf->SetX(180);
$pdf->Cell(100, 5, 'Tel: ' . $client_phone, 0, 1);
if (!empty($client_email)) {
   $pdf->SetX(180);
   $pdf->Cell(100, 5, 'Email: ' . $client_email, 0, 1);
}
if (!empty($client_address)) {
   $pdf->SetX(180);
   $pdf->Cell(100, 5, 'Adresa: ' . $client_address, 0, 1);
}

// Add some space
$pdf->Ln(10);

// Title
$pdf->SetFont('Arial', 'B', 16);
$pdf->Cell(0, 10, 'RAPORT PRODUCTIE NR. ' . $worksheet_display_id, 0, 1, 'C');

// Responsible
$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(0, 6, 'Responsabil: ' . $responsible_name, 0, 1, 'C');

// Add some space
$pdf->Ln(5);

// Adjust the table header cell widths to use the full A4 landscape width
// Change this section:
$pdf->SetFillColor(230, 230, 230);
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(80, 7, 'Denumire Produs', 1, 0, 'C', true);
$pdf->Cell(15, 7, 'UM', 1, 0, 'C', true);
$pdf->Cell(85, 7, 'Materiale Utilizate', 1, 0, 'C', true);
$pdf->Cell(45, 7, 'Cost Productie', 1, 0, 'C', true);
$pdf->Cell(35, 7, 'Pret Produs', 1, 0, 'C', true);
$pdf->Cell(20, 7, 'Cantitate', 1, 1, 'C', true);

// Table content
$pdf->SetFont('Arial', '', 9);
$total_production_cost = 0;
$total_product_price = 0;

if (count($products) > 0) {
    foreach ($products as $product) {
        // Remove diacritics from product name and description
        $product_name = removeDiacritics($product['name']);
        $product_description = removeDiacritics($product['description']);
        
        // Get materials used for this product from the database
        $stmt = $conn->prepare("SELECT wm.*, m.name as material_name, m.unit as material_unit, m.price as material_price 
                              FROM worksheet_materials wm 
                              LEFT JOIN materials m ON wm.material_id = m.id 
                              WHERE wm.product_id = ?");
        $stmt->bind_param("i", $product['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $used_materials = $result->fetch_all(MYSQLI_ASSOC);
        
        $materials_text = '';
        $material_cost = 0;
        
        foreach ($used_materials as $mat) {
            $material_name = $mat['is_custom'] ? removeDiacritics($mat['material_name']) : removeDiacritics($mat['material_name']);
            $material_unit = $mat['is_custom'] ? $mat['unit'] : $mat['material_unit'];
            $material_price = $mat['is_custom'] ? 0 : $mat['material_price']; // Custom materials don't have a price in the database
            
            $cost = $mat['quantity'] * $material_price;
            $material_cost += $cost;
            
            $materials_text .= $material_name . ' (' . $mat['quantity'] . ' ' . $material_unit . '): ' . 
                             number_format($cost, 2, ',', '.') . " RON\n";
        }
        
        // If no materials were found, show a message
        if (empty($used_materials)) {
            $materials_text = "Nu s-au specificat materiale";
        }
        
        // Calculate the number of lines needed for each cell
        $product_name_lines = $pdf->NbLines(80, $product_name);
        $materials_lines = $pdf->NbLines(85, $materials_text);
        
        // Determine the maximum number of lines needed for this row
        $max_lines = max($product_name_lines, $materials_lines, 1);
        $row_height = max(5 * $max_lines, 7);
        
        // Product name - use MultiCell instead of Cell for wrapping
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->MultiCell(80, $row_height / $max_lines, $product_name, 1, 'L');
        $pdf->SetXY($x + 80, $y);
        
        // Unit of measure (UM) - assuming "buc" (piece) as default
        $pdf->Cell(15, $row_height, 'buc', 1, 0, 'C');
        
        // Materials used
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->MultiCell(85, $row_height / max($materials_lines, 1), $materials_text, 1, 'L');
        $pdf->SetXY($x + 85, $y);
        
        // Production cost
        $unit_cost = $material_cost / max($product['quantity'], 1); // Avoid division by zero
        $total_cost = $material_cost;
        $total_production_cost += $total_cost;
        
        $cost_text = number_format($unit_cost, 2, ',', '.') . ' RON/buc' . "\n" . 
                    'Total: ' . number_format($total_cost, 2, ',', '.') . ' RON';
        
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->MultiCell(45, $row_height / 2, $cost_text, 1, 'R');
        $pdf->SetXY($x + 45, $y);
        
        // Product price
        $product_price = $product['price'];
        $total_price = $product_price * $product['quantity'];
        $total_product_price += $total_price;
        
        $price_text = number_format($product_price, 2, ',', '.') . ' RON/buc' . "\n" . 
                     'Total: ' . number_format($total_price, 2, ',', '.') . ' RON';
        
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->MultiCell(35, $row_height / 2, $price_text, 1, 'R');
        $pdf->SetXY($x + 35, $y);
        
        // Quantity
        $pdf->Cell(20, $row_height, $product['quantity'], 1, 1, 'C');
    }
} else {
    $pdf->Cell(280, 7, 'Nu exista produse adaugate pentru aceasta fisa de lucru.', 1, 1, 'C');
}

// Totals - adjust the width to match the table
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(180, 7, 'Total Cost Productie:', 1, 0, 'R');
$pdf->Cell(100, 7, number_format($total_production_cost, 2, ',', '.') . ' RON', 1, 1, 'R');

$pdf->Cell(180, 7, 'Total Pret Produse:', 1, 0, 'R');
$pdf->Cell(100, 7, number_format($total_product_price, 2, ',', '.') . ' RON', 1, 1, 'R');

// Profit margin
$profit = $total_product_price - $total_production_cost;
$profit_margin = ($total_production_cost > 0) ? ($profit / $total_production_cost * 100) : 0;

$pdf->Cell(180, 7, 'Profit:', 1, 0, 'R');
$pdf->Cell(100, 7, number_format($profit, 2, ',', '.') . ' RON (' . number_format($profit_margin, 2) . '%)', 1, 1, 'R');

// Add some space
$pdf->Ln(15);

// Signature areas - shortened lines
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(140, 6, 'Intocmit de:', 0, 0, 'L');
$pdf->Cell(140, 6, 'Aprobat:', 0, 1, 'L');
$pdf->Cell(140, 10, '', 0, 0, 'C');  // No bottom border
$pdf->Cell(140, 10, '', 0, 1, 'C');  // No bottom border

// Output PDF
$pdf_filename = 'Raport_Productie_' . $worksheet_id . '_' . date('Ymd') . '.pdf';
$pdf->Output('D', $pdf_filename);
?>
