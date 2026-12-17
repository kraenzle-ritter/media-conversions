<?php

use KraenzleRitter\FormatValidation\CameraRaw;

/*
| The conversions, by format group: image, application, video, text, audio
| (ConversionTable::group()), as Anton groups media into collections. Within
| a group the conversions in this order (web before thumb: an office file's
| thumbnail is made from its web version), each a list of options; the first
| option whose `mime_types` take the master's type and whose binary is there
| makes it.
|
| Placeholders: {binary} (the program, as KraenzleRitter\FormatValidation\Tools
| finds it), {options}, {source} (the master, read only), {target},
| {srgb_profile}, {encoding} (plain text), {web} (the web version made
| before). `extension` names the derivative's file type.
|
| How long a conversion may run (anton#738): `timeout` in seconds,
| Converter::DefaultTimeout (900) without one. Audio and video add
| `timeout_per_second` times the recording's duration. Measured on a
| production server (24.10.2026): the largest image, 482 megapixels, takes
| 21–78 s for its access copy; a video of 190 minutes about 53 minutes.
| ImageMagick's own policy on the servers stops at 900 s, so the images get a
| little more.
*/

/*
 * What ImageMagick reads (anton#711): besides the usual, JPEG 2000, BMP and
 * camera raw. Raw is decoded by LibRaw, chosen by the file's extension; a NEF
 * read as the TIFF it also is would give the small preview of its first
 * directory. The master must keep its extension.
 */
/*
 * Word processing documents and presentations (anton#714, #719): the PDF
 * access copy is LibreOffice's; its first page is the thumbnail ({web}). A
 * presentation's speaker notes are not in it.
 * Every run gets a profile of its own, or runs side by side block each
 * other, and at most five minutes. LibreOffice does not always lay out a
 * DOCX as Word does (fonts, page breaks, tables, fields): the copy is a
 * view, not evidence of how the document looked.
 */
$wordProcessing = [
    'application/vnd.oasis.opendocument.text',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/msword',
    'text/rtf',
    'application/rtf',
    'application/vnd.oasis.opendocument.presentation',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/vnd.ms-powerpoint',
];
$wordProcessingWeb = [
    'mime_types' => $wordProcessing,
    'binary' => 'soffice',
    'extension' => 'pdf',
    // The command stops LibreOffice after 300 s itself.
    'timeout' => 360,
    'command' => 'w=$(mktemp -d) && timeout 300 {binary} --headless --norestore -env:UserInstallation=file://$w/profile --convert-to pdf --outdir $w/out {source} >/dev/null 2>&1; f=$(ls $w/out/*.pdf 2>/dev/null | head -1); [ -n "$f" ] && mv "$f" {target}; s=$?; rm -rf "$w"; exit $s',
];
$wordProcessingThumb = [
    'mime_types' => $wordProcessing,
    'binary' => 'pdftoppm',
    'extension' => 'jpg',
    'timeout' => 300,
    'command' => '{binary} -cropbox -f 1 -l 1 -scale-to 620 -jpeg {web} > {target}',
];

/*
 * Audio and video ffmpeg reads (anton#718): FLAC, AAC/M4A, AIFF, Ogg/Opus,
 * WAV variants, Matroska and Windows Media audio; Matroska, AVI, WebM, MXF,
 * Windows Media, MPEG and MPEG-TS video. The access copy is MP3 or H.264
 * MP4. finfo's own names for some of them are here too, and
 * KraenzleRitter\FormatValidation\AvFormats corrects those it gets wrong.
 */
$audio = [
    'audio/x-wav', 'audio/wav', 'audio/vnd.wave', 'audio/mpeg',
    'audio/flac', 'audio/x-flac', 'audio/mp4', 'audio/x-m4a', 'audio/aac',
    'audio/x-aiff', 'audio/aiff', 'audio/ogg', 'audio/opus',
    'audio/x-matroska', 'audio/x-ms-wma',
];
$videos = [
    'video/mp4', 'video/quicktime', 'video/mpeg',
    'video/x-matroska', 'video/x-msvideo', 'video/avi', 'video/webm',
    'application/mxf', 'video/x-ms-wmv', 'video/x-ms-asf', 'video/mp2t',
];

$images = [
    'image/jpeg', 'image/png', 'image/tiff', 'image/heic', 'image/heif', 'image/gif', 'image/webp',
    'image/jp2', 'image/jpx', 'image/bmp', 'image/x-ms-bmp',
    ...CameraRaw::mimeTypes(),
];

return [

    /*
     * Image derivatives are converted to sRGB before -strip removes the ICC
     * profile: a browser reads an untagged JPEG as sRGB, so a master in
     * eciRGB, Adobe RGB or ProPhoto would otherwise look flat (anton#638).
     * -profile converts only when the master embeds a profile; -colorspace
     * sRGB covers untagged CMYK. {srgb_profile} is filled in by
     * Converter::srgbProfilePath().
     */
    'image' => [
        'web' => [
            [
                'mime_types' => $images,
                'binary' => 'magick',
                'extension' => 'jpg',
                'timeout' => 1200,
                'command' => '{binary} {source} -profile {srgb_profile} -colorspace sRGB -background white -flatten -auto-orient -resize 1200x -strip -quality 70 -interlace plane {target}',
            ],
            [
                'mime_types' => $images,
                'binary' => 'convert',
                'extension' => 'jpg',
                'timeout' => 1200,
                'command' => '{binary} -limit memory 4GiB -limit map 32GiB {source} -profile {srgb_profile} -colorspace sRGB -auto-orient -background white -flatten -resize 1200x -interlace plane -strip -quality 80 {target}',
            ],
        ],
        'thumb' => [
            [
                'mime_types' => $images,
                'binary' => 'magick',
                'extension' => 'jpg',
                'timeout' => 1200,
                'command' => '{binary} {source} -profile {srgb_profile} -colorspace sRGB -background white -flatten -auto-orient -resize 430x -strip -quality 70 -interlace plane {target}',
            ],
            [
                'mime_types' => $images,
                'binary' => 'convert',
                'extension' => 'jpg',
                'timeout' => 1200,
                'command' => '{binary} -limit memory 4GiB -limit map 32GiB {source} -profile {srgb_profile} -colorspace sRGB -auto-orient -background white -flatten -resize 430x -interlace plane -strip -quality 70 {target}',
            ],
        ],
    ],

    'application' => [
        'web' => [
            [
                'mime_types' => ['application/pdf'],
                'binary' => 'gs',
                'extension' => 'pdf',
                // Not measured, hence generous.
                'timeout' => 1800,
                // -dFastWebView removed: incompatible with PDFs containing Object Streams /
                // XRefStm (i.e. essentially any PDF >= 1.5). Ghostscript silently writes
                // empty content streams in that case (anton#138).
                'command' => '{binary} -sDEVICE=pdfwrite -dPDFSETTINGS=/ebook -dNOPAUSE -dQUIET -dBATCH -sOutputFile={target} {source}',
            ],
            $wordProcessingWeb,
            // Spreadsheets get no access copy, only the download (anton#719,
            // AK 23.10.2026): a PDF of a table loses formulas and hidden rows.
        ],
        'thumb' => [
            [
                'mime_types' => ['application/pdf'],
                'binary' => 'pdftoppm',
                'extension' => 'jpg',
                'timeout' => 300,
                // The page as the viewer and the access copy show it: without
                // -cropbox pdftoppm draws the whole MediaBox (anton#797).
                'command' => '{binary} -cropbox -f 1 -l 1 -scale-to 620 -jpeg {source} > {target}',
            ],
            $wordProcessingThumb,
        ],
    ],

    'video' => [
        'web' => [
            [
                'mime_types' => $videos,
                'binary' => 'ffmpeg',
                'extension' => 'mp4',
                'timeout' => 600,
                'timeout_per_second' => 1,
                // -2 and not -1: libx264 with yuv420p takes an even height
                // only.
                'command' => '{binary} -y -i {source} -codec:v libx264 -codec:a mp3 -pix_fmt yuv420p -crf 28 -vf scale=1280:-2 -movflags +faststart -preset medium -threads 4 {target}',
            ],
        ],
        'poster' => [
            [
                'mime_types' => $videos,
                'binary' => 'ffmpeg',
                'extension' => 'jpg',
                // One frame.
                'timeout' => 300,
                'options' => '-ss 2',
                'command' => '{binary} -y {options} -i {source} -vframes 1 -q:v 2 {target}',
            ],
        ],
        // A smaller frame for lists and galleries, with the same -ss 2 seek
        // as the poster so it is not the black first frame.
        'thumb' => [
            [
                'mime_types' => $videos,
                'binary' => 'ffmpeg',
                'extension' => 'jpg',
                // One frame.
                'timeout' => 300,
                'options' => '-ss 2',
                'command' => '{binary} -y {options} -i {source} -vframes 1 -vf scale=430:-1 -q:v 5 {target}',
            ],
        ],
    ],

    /*
     * Plain text (anton#715): the access copy is the text in UTF-8, decoded
     * from the encoding recorded in the master's characteristics ({encoding},
     * KraenzleRitter\FormatValidation\TextCharacteristics), so a browser shows the umlauts of a
     * Windows-1252 file as written.
     */
    'text' => [
        'web' => [
            [
                'mime_types' => ['text/plain'],
                'binary' => 'iconv',
                'extension' => 'txt',
                'timeout' => 300,
                'command' => '{binary} -f {encoding} -t UTF-8 -o {target} {source}',
            ],
            // RTF is text/rtf, so it lands here.
            $wordProcessingWeb,
        ],
        'thumb' => [
            $wordProcessingThumb,
        ],
    ],

    'audio' => [
        'web' => [
            [
                'mime_types' => $audio,
                'binary' => 'ffmpeg',
                'extension' => 'mp3',
                'timeout' => 600,
                'timeout_per_second' => 1,
                'command' => '{binary} -hide_banner -loglevel panic -i {source} -vn -ar 22050 -ac 2 -b:a 128k -f mp3 -y -threads 4 {target}',
            ],
        ],
    ],
];
