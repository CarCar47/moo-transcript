# Fonts

## Great Vibes Regular: the graduate's name on diplomas

Added 12/16/2026 for the Naples Medical & Laser Academy diploma templates (Electrology and Medical Assisting),
whose graduate-name line is left blank for this system to fill. The same font names the graduate on the transcript
and diploma side, so both match.

| File | What it is |
|---|---|
| `GreatVibes-Regular.ttf` | The source font, unchanged (SHA-256 `8d509802186f1b51572531ecf313e8098f9a5bfdfaca93f0c9b34467f9982d15`) |
| `OFL.txt` | Its license: SIL Open Font License 1.1 (bundling with software is allowed; the license travels with it) |
| `greatvibes.php`, `greatvibes.z`, `greatvibes.ctg.z` | The TCPDF font files, made from the TTF with TCPDF 6.10.0's own `TCPDF_FONTS::addTTFfont($ttf, 'TrueTypeUnicode', '', 32, $outdir)` (font name `greatvibes`) |

Source: the official Google Fonts repository, `github.com/google/fonts`, folder `ofl/greatvibes` (designer Robert
Leuschke), downloaded 12/16/2026.

### Using it

```php
$pdf->AddFont('greatvibes', '', $CFG->dirroot . '/grade/report/transcript/fonts/greatvibes.php');
$pdf->SetFont('greatvibes', '', 32);
```

TCPDF finds `greatvibes.z` and `greatvibes.ctg.z` next to `greatvibes.php`; the font is embedded (subset) in the PDF.

### The diploma name field

The field boxes come from the template's layout file (handbook-maintainer
`schools/Naples/diploma/art/layout.json`, `fields`): graduate name 32 pt, navy `#012C45`, centered on the name line
(PDF points from the bottom left: x 228, line at y 351.6, width 336). Place it by its baseline: `SetXY(x, 612 - 351.6 - 4)`
then `Cell(336, 36, $name, 0, 0, 'C', false, '', 0, false, 'L', 'B')`. With `$calign = 'L'` the Y given is the font
baseline (TCPDF `getCellCode`), so the name sits 4 pt above the printed line. Checked 12/16/2026 by stamping a sample
name onto the Medical Assisting template with FPDI (`vendor/setasign`): the name sits on the line, clear of the text
above it.
