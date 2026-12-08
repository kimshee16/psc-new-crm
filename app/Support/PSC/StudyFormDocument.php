<?php

namespace App\Support\PSC;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class StudyFormDocument
{
    public function rows(array $sections, array $answers): array
    {
        $rows = [];
        foreach ($sections as [$heading, $fields]) {
            foreach ($fields as $key => $field) {
                $value = $answers[$key] ?? null;
                if ($value === null || $value === '' || $value === []) {
                    continue;
                }
                $type = $field[1] ?? null;
                $signature = $type === 'signature';
                if ($signature && ! preg_match('/\Adata:image\/png;base64,[a-zA-Z0-9+\/=]+\z/D', $value)) {
                    continue;
                }
                $rows[$heading][] = [
                    'label' => $field[0], 'signature' => $signature,
                    'value' => match (true) {
                        is_array($value) => implode(', ', $value),
                        in_array($type, ['yesno', 'checkbox'], true) => $value ? 'Yes' : 'No',
                        default => (string) $value,
                    },
                ];
            }
        }

        return $rows;
    }

    public function word(string $title, array $sections, array $answers)
    {
        $file = tempnam(sys_get_temp_dir(), 'study-form-');
        if ($file === false) {
            throw new RuntimeException('Could not create the Word export.');
        }
        $zip = new ZipArchive;
        try {
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the Word export.');
            }
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="png" ContentType="image/png"/>'
                .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
            $base = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
            $zip->addFromString('_rels/.rels', $rels.'<Relationship Id="rId1" Type="'.$base.'officeDocument" Target="word/document.xml"/></Relationships>');
            $body = $this->paragraph($title, true);
            foreach ($this->rows($sections, $answers) as $heading => $rows) {
                $body .= $this->paragraph($heading, true);
                foreach ($rows as $row) {
                    if ($row['signature']) {
                        $body .= $this->paragraph($row['label']).$this->drawing();
                        $zip->addFromString('word/media/signature.png', base64_decode(substr($row['value'], strlen('data:image/png;base64,')), true));
                        $zip->addFromString('word/_rels/document.xml.rels', $rels.'<Relationship Id="rId1" Type="'.$base.'image" Target="media/signature.png"/></Relationships>');
                    } else {
                        $body .= $this->paragraph($row['label'].' - '.$row['value']);
                    }
                }
            }
            $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?>'
                .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
                .' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
                .' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
                .' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"'
                .' xmlns:r="'.rtrim($base, '/').'"><w:body>'.$body.'</w:body></w:document>');
            if (! $zip->close()) {
                throw new RuntimeException('Could not save the Word export.');
            }

            return response()->download($file, 'study-form.docx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend();
        } catch (\Throwable $error) {
            File::delete($file);
            throw $error;
        }
    }

    private function paragraph(string $value, bool $bold = false): string
    {
        $xml = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
        $lines = preg_split('/\R/u', $xml);
        $escaped = array_map(fn ($line) => htmlspecialchars($line, ENT_QUOTES | ENT_XML1, 'UTF-8'), $lines);

        return '<w:p><w:r>'.($bold ? '<w:rPr><w:b/></w:rPr>' : '').'<w:t xml:space="preserve">'
            .implode('</w:t><w:br/><w:t xml:space="preserve">', $escaped).'</w:t></w:r></w:p>';
    }

    private function drawing(): string
    {
        return '<w:p><w:r><w:drawing><wp:inline><wp:extent cx="2857500" cy="857250"/>'
            .'<wp:docPr id="1" name="Signature"/><a:graphic>'
            .'<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            .'<pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="Signature"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="2857500" cy="857250"/></a:xfrm>'
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            .'</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }
}
