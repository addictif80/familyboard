<?php
namespace App\Core;

/**
 * Contrôles des pièces jointes reçues sur l'adresse de scan d'une famille. Entrée NON fiable
 * (n'importe qui peut écrire à l'adresse, l'expéditeur lui-même peut transférer un fichier piégé) :
 * liste blanche stricte d'extensions, contenu réel vérifié, macros Office refusées.
 */
class MailScanFiles
{
    public const MAX_SIZE = 20 * 1024 * 1024;

    /** Extensions directement exploitables par le module Documents (PDF / images). */
    public const DIRECT = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];

    /** Bureautique : convertie en PDF (LibreOffice) avant rangement. */
    public const OFFICE = ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp'];

    /** Formats pouvant embarquer des macros : refusés d'emblée, comme dans le webmail. */
    public const MACRO_EXTENSIONS = ['docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'xlsb', 'pptm', 'potm', 'ppsm', 'ppam', 'sldm'];

    public static function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    /** @return array{kind:string,reason:?string} kind = direct|office|rejected */
    public static function classify(string $name, string $path, int $size): array
    {
        if ($size <= 0) return ['kind' => 'rejected', 'reason' => 'empty'];
        if ($size > self::MAX_SIZE) return ['kind' => 'rejected', 'reason' => 'too_large'];

        $ext = self::extension($name);
        if (in_array($ext, self::MACRO_EXTENSIONS, true)) return ['kind' => 'rejected', 'reason' => 'macros'];

        if (isset(self::DIRECT[$ext])) {
            $real = strtolower((string)@mime_content_type($path));
            if ($real !== self::DIRECT[$ext]) return ['kind' => 'rejected', 'reason' => 'content_mismatch'];
            if (str_starts_with($real, 'image/') && @getimagesize($path) === false) return ['kind' => 'rejected', 'reason' => 'content_mismatch'];
            return ['kind' => 'direct', 'reason' => null];
        }

        if (in_array($ext, self::OFFICE, true)) {
            if (self::hasMacros($path, $ext)) return ['kind' => 'rejected', 'reason' => 'macros'];
            if (!self::looksLikeOffice($path, $ext)) return ['kind' => 'rejected', 'reason' => 'content_mismatch'];
            return ['kind' => 'office', 'reason' => null];
        }

        return ['kind' => 'rejected', 'reason' => 'type_not_allowed'];
    }

    private static function isZipFormat(string $ext): bool
    {
        return in_array($ext, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true);
    }

    /** Le contenu correspond-il à la famille de format annoncée par l'extension ? */
    public static function looksLikeOffice(string $path, string $ext): bool
    {
        if (self::isZipFormat($ext)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) return false;
            $ok = match ($ext) {
                'docx' => $zip->locateName('word/document.xml') !== false,
                'xlsx' => $zip->locateName('xl/workbook.xml') !== false,
                'pptx' => $zip->locateName('ppt/presentation.xml') !== false,
                default => ($zip->locateName('mimetype') !== false && $zip->locateName('content.xml') !== false),
            };
            $zip->close();
            return $ok;
        }
        // Formats binaires OLE2 (.doc/.xls/.ppt) : signature D0 CF 11 E0 A1 B1 1A E1.
        $h = @file_get_contents($path, false, null, 0, 8);
        return $h === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
    }

    /** Détecte un projet VBA / des scripts embarqués, quelle que soit l'extension annoncée. */
    public static function hasMacros(string $path, string $ext): bool
    {
        if (self::isZipFormat($ext)) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) return false;
            $found = false;
            for ($i = 0; $i < min($zip->numFiles, 5000); $i++) {
                $n = strtolower((string)$zip->getNameIndex($i));
                if (str_contains($n, 'vbaproject') || str_starts_with($n, 'basic/') || str_starts_with($n, 'scripts/')
                    || str_contains($n, 'macrosheets/') || str_ends_with($n, '.bin') && str_contains($n, 'macro')) {
                    $found = true;
                    break;
                }
            }
            $zip->close();
            return $found;
        }
        // OLE2 : les noms de flux sont en UTF-16LE dans le répertoire du conteneur.
        $data = @file_get_contents($path, false, null, 0, self::MAX_SIZE);
        if ($data === false) return false;
        // Noms de flux propres à VBA seulement : "VBA" ou "Macros" seuls apparaissent dans du texte ordinaire.
        foreach (['_VBA_PROJECT', 'PROJECTwm'] as $needle) {
            if (str_contains($data, mb_convert_encoding($needle, 'UTF-16LE', 'UTF-8'))) return true;
        }
        return false;
    }

    /** Conversion Office → PDF avec LibreOffice (borné en temps, profil jetable). null si indisponible/échec. */
    public static function convertToPdf(string $path, string $ext, string $workDir): ?string
    {
        $bin = OcrHelper::findBinary('soffice') ?: OcrHelper::findBinary('libreoffice');
        if ($bin === '') return null;

        $in = $workDir . '/in.' . preg_replace('/[^a-z0-9]/', '', $ext);
        if (!@copy($path, $in)) return null;
        $profile = $workDir . '/profile';
        $cmd = 'timeout 90 ' . escapeshellarg($bin)
            . ' -env:UserInstallation=file://' . $profile
            . ' --headless --norestore --convert-to pdf --outdir ' . escapeshellarg($workDir)
            . ' ' . escapeshellarg($in) . ' >/dev/null 2>&1';
        exec($cmd, $out, $code);
        $pdf = $workDir . '/in.pdf';
        return ($code === 0 && is_file($pdf) && filesize($pdf) > 0) ? $pdf : null;
    }
}
