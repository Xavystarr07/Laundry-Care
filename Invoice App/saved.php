<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Saved invoices — Laundry Care</title>
<link rel="stylesheet" href="monthly_statement/css/statement.css">
<link rel="stylesheet" href="html_css/manage.css">
</head>
<body>
<main class="wide">
    <nav class="nav2"><a class="back" href="invoice_generator.php">⟵ Back to invoice</a><a href="monthly_statement/monthly_statement.php">Statements</a><a href="prices.php">Price list</a></nav>
    <h1>Saved invoices <span id="cnt">Loading…</span></h1>
    <div class="tools">
        <input class="in" id="q" placeholder="Search invoice no, hotel, date, amount or item…" autocomplete="off">
        <select class="in" id="fH" style="flex:none;min-width:0;width:170px"></select>
        <input class="in" id="fU" placeholder="Unit" style="flex:none;min-width:0;width:90px">
        <input class="in" id="fF" type="date" title="From" style="flex:none;min-width:0;width:auto">
        <input class="in" id="fT" type="date" title="To" style="flex:none;min-width:0;width:auto">
        <input class="in" id="fX" placeholder="Exclude invoice no's (e.g. 21068, 21070-21075)" title="Left out of the printed report" style="flex:none;min-width:0;width:270px">
        <button type="button" class="btn" id="rep">🖨️ Print report</button>
    </div>
    <div class="panel"><table class="mt" id="tb"></table></div>
</main>
<div class="modal" id="m" hidden><div class="mcard"><h2 id="mTitle"></h2><div id="mBody"></div><div class="mfoot" id="mFoot"></div></div></div>
<script src="js/priceList.php"></script>
<script src="js/lcData.php"></script>
<script src="js/hotelData.js"></script>
<script src="js/saved.js"></script>
</body>
</html>
