param([string]$Path)

Add-Type -AssemblyName System.IO.Compression.FileSystem
$z = [System.IO.Compression.ZipFile]::OpenRead($Path)
$e = $z.GetEntry('word/styles.xml')
$r = New-Object System.IO.StreamReader($e.Open())
$x = $r.ReadToEnd()
$r.Dispose(); $z.Dispose()

if ($x -match '(?s)<w:docDefaults>.*?</w:docDefaults>') {
    $dd = $Matches[0]
    $f = [regex]::Match($dd, '<w:rFonts[^>]*>')
    if ($f.Success) { Write-Output ("docDefault font: " + $f.Value) }
    $s = [regex]::Match($dd, '<w:sz w:val="(\d+)"')
    if ($s.Success) { Write-Output ("docDefault size (half-pt): " + $s.Groups[1].Value + " = " + ([int]$s.Groups[1].Value / 2) + "pt") }
    $s2 = [regex]::Match($dd, '<w:szCs w:val="(\d+)"')
    if ($s2.Success) { Write-Output ("docDefault szCs: " + $s2.Groups[1].Value) }
}

$m = [regex]::Match($x, '(?s)<w:style w:type="paragraph"[^>]*w:default="1"[^>]*>.*?</w:style>')
if ($m.Success) {
    Write-Output "default paragraph style:"
    foreach ($mm in [regex]::Matches($m.Value, '<w:rFonts[^>]*/>|<w:sz [^>]*/>|<w:jc[^>]*/>')) {
        Write-Output ("  " + $mm.Value)
    }
}

$theme = $null
try {
    $z2 = [System.IO.Compression.ZipFile]::OpenRead($Path)
    $te = $z2.GetEntry('word/theme/theme1.xml')
    if ($te) {
        $tr = New-Object System.IO.StreamReader($te.Open())
        $tx = $tr.ReadToEnd()
        $tr.Dispose()
        $mj = [regex]::Match($tx, '<a:latin typeface="([^"]*)"')
        if ($mj.Success) { Write-Output ("theme major font: " + $mj.Groups[1].Value) }
    }
    $z2.Dispose()
} catch { }
