param([string]$Path)

Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead($Path)

function Read-ZipEntry([System.IO.Compression.ZipArchive]$z, [string]$name) {
    $e = $z.GetEntry($name)
    if (-not $e) { return $null }
    $r = New-Object System.IO.StreamReader($e.Open())
    $x = $r.ReadToEnd(); $r.Dispose()
    return $x
}

$W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'

# --- media (logos/images) ---
$media = @($zip.Entries | Where-Object { $_.FullName -like 'word/media/*' } | ForEach-Object { "$($_.FullName) ($($_.Length) bytes)" })
if ($media.Count) { Write-Output "MEDIA:"; $media | ForEach-Object { Write-Output "  $_" } } else { Write-Output "MEDIA: (none)" }

# --- image rels + placement ---
$docXml = Read-ZipEntry $zip 'word/document.xml'
$relsXml = Read-ZipEntry $zip 'word/_rels/document.xml.rels'
$ridMap = @{}
if ($relsXml) {
    foreach ($rel in [regex]::Matches($relsXml, '<Relationship Id="([^"]+)"[^>]*Target="([^"]+)"')) {
        $ridMap[$rel.Groups[1].Value] = $rel.Groups[2].Value
    }
}

$doc = [xml]$docXml
$ns = New-Object System.Xml.XmlNamespaceManager($doc.NameTable)
$ns.AddNamespace('w', $W)
$ns.AddNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main')
$ns.AddNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
$ns.AddNamespace('wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing')

Write-Output "IMAGES PLACED:"
$foundImage = $false
foreach ($blip in $doc.SelectNodes('//a:blip', $ns)) {
    $foundImage = $true
    $rid = $blip.GetAttribute('embed', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
    $target = if ($ridMap.ContainsKey($rid)) { $ridMap[$rid] } else { '?' }
    # nearest extent
    $anc = $blip.ParentNode
    while ($anc -and $anc.LocalName -ne 'inline' -and $anc.LocalName -ne 'anchor') { $anc = $anc.ParentNode }
    $extent = ''
    if ($anc) {
        $ext = $anc.SelectSingleNode('./wp:extent', $ns)
        if ($ext) {
            $cx = [int64]$ext.GetAttribute('cx'); $cy = [int64]$ext.GetAttribute('cy')
            $extent = ("{0:N2}in x {1:N2}in" -f ($cx / 914400), ($cy / 914400))
        }
        $posH = $anc.SelectSingleNode('./wp:positionH', $ns)
        $posV = $anc.SelectSingleNode('./wp:positionV', $ns)
        if ($posH) { $extent += " alignH=" + $posH.GetAttribute('align') }
        if ($posV) { $extent += " alignV=" + $posV.GetAttribute('align') }
    }
    Write-Output "  $target  [$extent]"
}
if (-not $foundImage) { Write-Output "  (none)" }

# --- header files ---
$headers = @($zip.Entries | Where-Object { $_.FullName -match 'word/header\d*\.xml$' })
if ($headers.Count) { Write-Output "HEADER PARTS: $($headers.FullName -join ', ')" } else { Write-Output "HEADER PARTS: (none)" }

# --- paragraph borders (horizontal lines) ---
Write-Output "PARAGRAPH BORDERS (lines):"
$foundPbdr = $false
foreach ($p in $doc.SelectNodes('//w:p', $ns)) {
    $pbdr = $p.SelectSingleNode('./w:pPr/w:pBdr', $ns)
    if (-not $pbdr) { continue }
    $foundPbdr = $true
    $txt = (($p.SelectNodes('.//w:t', $ns) | ForEach-Object { $_.'#text' }) -join '')
    $parts = @()
    foreach ($b in $pbdr.ChildNodes) {
        $attr = ''
        foreach ($a in $b.Attributes) { $attr += " $($a.LocalName)=$($a.Value)" }
        $parts += "$($b.LocalName)$attr"
    }
    Write-Output "  [$($parts -join '; ')] text='$txt'"
}
if (-not $foundPbdr) { Write-Output "  (none)" }

# --- paragraph spacing (spaces) ---
Write-Output "PARAGRAPH SPACING (unique before/after/line):"
$spaces = @{}
foreach ($sp in $doc.SelectNodes('//w:pPr/w:spacing', $ns)) {
    $before = $sp.GetAttribute('before', $W); if (-not $before) { $before = '0' }
    $after = $sp.GetAttribute('after', $W); if (-not $after) { $after = '0' }
    $line = $sp.GetAttribute('line', $W); if (-not $line) { $line = 'auto' }
    $rule = $sp.GetAttribute('lineRule', $W); if (-not $rule) { $rule = '' }
    $key = "before=$before after=$after line=$line $rule"
    if (-not $spaces.ContainsKey($key)) { $spaces[$key] = 0 }
    $spaces[$key]++
}
foreach ($k in ($spaces.Keys | Sort-Object)) { Write-Output "  $k  (x$($spaces[$k]))" }

# --- table structure: borders, cell margins, widths, layout ---
Write-Output "TABLES:"
$ti = 0
foreach ($tbl in $doc.SelectNodes('//w:tbl', $ns)) {
    $ti++
    $props = @()
    $layout = $tbl.SelectSingleNode('./w:tblPr/w:tblLayout', $ns)
    if ($layout) { $props += "layout=" + $layout.GetAttribute('type', $W) }
    $tw = $tbl.SelectSingleNode('./w:tblPr/w:tblW', $ns)
    if ($tw) { $props += "tblW=" + $tw.GetAttribute('w', $W) + " type=" + $tw.GetAttribute('type', $W) }
    $jc = $tbl.SelectSingleNode('./w:tblPr/w:jc', $ns)
    if ($jc) { $props += "jc=" + $jc.GetAttribute('val', $W) }
    $borders = $tbl.SelectSingleNode('./w:tblPr/w:tblBorders', $ns)
    if ($borders) {
        $bs = @()
        foreach ($b in $borders.ChildNodes) {
            $val = $b.GetAttribute('val', $W); $sz = $b.GetAttribute('sz', $W)
            $bs += "$($b.LocalName)=$val" + $(if ($sz) { "($sz)" } else { "" })
        }
        $props += "borders: " + ($bs -join ' ')
    } else { $props += "borders: (inherit/none explicit)" }
    $cellMar = $tbl.SelectSingleNode('./w:tblPr/w:tblCellMar', $ns)
    if ($cellMar) {
        $cm = @()
        foreach ($m in $cellMar.ChildNodes) { $cm += "$($m.LocalName)=$($m.GetAttribute('w', $W))" }
        $props += "cellMar: " + ($cm -join ' ')
    } else { $props += "cellMar: (default)" }
    $grid = @($tbl.SelectNodes('./w:tblGrid/w:gridCol', $ns) | ForEach-Object { $_.GetAttribute('w', $W) })
    $rows = $tbl.SelectNodes('./w:tr', $ns).Count
    $cellBorders = $tbl.SelectNodes('.//w:tcBorders', $ns).Count
    Write-Output "  table#$ti rows=$rows grid=[$($grid -join ', ')] $($props -join ' | ')"
    if ($cellBorders) { Write-Output "    (has $cellBorders tcBorders element(s): $($tbl.SelectSingleNode('.//w:tcBorders', $ns).OuterXml))" }
    # cell padding within first row cells
    $firstRow = $tbl.SelectSingleNode('./w:tr', $ns)
    if ($firstRow) {
        $ci = 0
        foreach ($tc in $firstRow.SelectNodes('./w:tc', $ns)) {
            $ci++
            $tcMar = $tc.SelectSingleNode('./w:tcPr/w:tcMar', $ns)
            $txt = (($tc.SelectNodes('.//w:t', $ns) | ForEach-Object { $_.'#text' }) -join '')
            if ($tcMar) {
                $tm = @()
                foreach ($m in $tcMar.ChildNodes) { $tm += "$($m.LocalName)=$($m.GetAttribute('w', $W))" }
                Write-Output "    cell$ci [$($tm -join ' ')] '$txt'"
            } else {
                Write-Output "    cell$ci (default mar) '$txt'"
            }
        }
    }
}
if (-not $ti) { Write-Output "  (none)" }

# --- section margins + header/footer distance ---
foreach ($sp in $doc.SelectNodes('//w:sectPr', $ns)) {
    $m = $sp.SelectSingleNode('./w:pgMar', $ns)
    if ($m) {
        Write-Output ("SECTION pgMar: top={0} right={1} bottom={2} left={3} header={4} footer={5}" -f `
            $m.GetAttribute('top', $W), $m.GetAttribute('right', $W), $m.GetAttribute('bottom', $W), `
            $m.GetAttribute('left', $W), $m.GetAttribute('header', $W), $m.GetAttribute('footer', $W))
    }
    $sz = $sp.SelectSingleNode('./w:pgSz', $W)
    if ($sz) { Write-Output ("SECTION pgSz: w={0} h={1}" -f $sz.GetAttribute('w', $W), $sz.GetAttribute('h', $W)) }
}

$zip.Dispose()
