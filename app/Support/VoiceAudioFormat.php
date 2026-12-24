<?php

namespace App\Support;

/** Detect real audio files without shell tools, including audio-only browser containers. */
final class VoiceAudioFormat
{
    /** @return array{mime: string, extension: string}|null */
    public static function inspect(string $path): ?array
    {
        $size = is_file($path) && is_readable($path) ? filesize($path) : false;
        if (! is_int($size) || $size === 0 || $size > 5 * 1024 * 1024) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $simple = [
            'audio/mpeg' => ['mime' => 'audio/mpeg', 'extension' => 'mp3'],
            'audio/ogg' => ['mime' => 'audio/ogg', 'extension' => 'ogg'],
            'audio/wav' => ['mime' => 'audio/wav', 'extension' => 'wav'],
            'audio/x-wav' => ['mime' => 'audio/wav', 'extension' => 'wav'],
            'audio/vnd.wave' => ['mime' => 'audio/wav', 'extension' => 'wav'],
        ];
        if (isset($simple[$mime])) {
            return $simple[$mime];
        }

        $bytes = file_get_contents($path);
        if (! is_string($bytes) || strlen($bytes) !== $size) {
            return null;
        }
        // PHP fileinfo often labels audio-only MediaRecorder containers as
        // video/webm or video/mp4. Never accept a container solely on that MIME.
        if (in_array($mime, ['audio/mp4', 'audio/m4a', 'audio/x-m4a', 'video/mp4', 'application/mp4'], true) && self::audioMp4($bytes)) {
            return ['mime' => 'audio/mp4', 'extension' => 'm4a'];
        }
        if (in_array($mime, ['audio/webm', 'video/webm'], true) && self::audioWebm($bytes)) {
            return ['mime' => 'audio/webm', 'extension' => 'webm'];
        }

        return null;
    }

    /** @return array<array{type: string, start: int, end: int}>|null */
    private static function mp4Boxes(string $data, int $start, int $end): ?array
    {
        $boxes = [];
        while ($start < $end) {
            if ($end - $start < 8) {
                return null;
            }
            $size = unpack('N', substr($data, $start, 4))[1];
            $type = substr($data, $start + 4, 4);
            $header = 8;
            if ($size === 1) {
                if ($end - $start < 16) {
                    return null;
                }
                $parts = unpack('Nhigh/Nlow', substr($data, $start + 8, 8));
                if ($parts['high'] !== 0) {
                    return null;
                }
                $size = $parts['low'];
                $header = 16;
            } elseif ($size === 0) {
                $size = $end - $start;
            }
            if ($size < $header || $size > $end - $start || count($boxes) > 10000) {
                return null;
            }
            $boxes[] = ['type' => $type, 'start' => $start + $header, 'end' => $start + $size];
            $start += $size;
        }

        return $boxes;
    }

    private static function audioMp4(string $data): bool
    {
        $top = self::mp4Boxes($data, 0, strlen($data));
        if ($top === null) {
            return false;
        }
        $audio = 0;
        foreach ($top as $box) {
            if ($box['type'] !== 'moov') {
                continue;
            }
            $children = self::mp4Boxes($data, $box['start'], $box['end']);
            if ($children === null) {
                return false;
            }
            foreach ($children as $track) {
                if ($track['type'] !== 'trak') {
                    continue;
                }
                $trackBoxes = self::mp4Boxes($data, $track['start'], $track['end']);
                if ($trackBoxes === null) {
                    return false;
                }
                $handlers = [];
                foreach ($trackBoxes as $media) {
                    if ($media['type'] !== 'mdia') {
                        continue;
                    }
                    $mediaBoxes = self::mp4Boxes($data, $media['start'], $media['end']);
                    if ($mediaBoxes === null) {
                        return false;
                    }
                    foreach ($mediaBoxes as $handler) {
                        if ($handler['type'] === 'hdlr' && $handler['end'] - $handler['start'] >= 12) {
                            $handlers[] = substr($data, $handler['start'] + 8, 4);
                        }
                    }
                }
                if ($handlers !== ['soun']) {
                    return false;
                }
                $audio++;
            }
        }

        return $audio > 0;
    }

    /** @return array{value: int, length: int, unknown: bool}|null */
    private static function vint(string $data, int $offset, int $end, bool $id): ?array
    {
        if ($offset >= $end) {
            return null;
        }
        $first = ord($data[$offset]);
        $mask = 128;
        $length = 1;
        while ($mask > 0 && ($first & $mask) === 0) {
            $mask >>= 1;
            $length++;
        }
        if ($mask === 0 || $length > ($id ? 4 : 8) || $offset + $length > $end) {
            return null;
        }
        $value = $id ? $first : ($first & ($mask - 1));
        $unknown = ! $id && $value === $mask - 1;
        for ($i = 1; $i < $length; $i++) {
            $byte = ord($data[$offset + $i]);
            $value = ($value << 8) | $byte;
            $unknown = $unknown && $byte === 255;
        }

        return ['value' => $value, 'length' => $length, 'unknown' => $unknown];
    }

    /** @return array<array{id: int, start: int, end: int}>|null */
    private static function ebmlElements(string $data, int $start, int $end, array $allowUnknown = []): ?array
    {
        $elements = [];
        while ($start < $end) {
            $id = self::vint($data, $start, $end, true);
            if ($id === null) {
                return null;
            }
            $size = self::vint($data, $start + $id['length'], $end, false);
            if ($size === null) {
                return null;
            }
            $body = $start + $id['length'] + $size['length'];
            if ($size['unknown'] && ! in_array($id['value'], $allowUnknown, true)) {
                return null;
            }
            $length = $size['unknown'] ? $end - $body : $size['value'];
            if ($length > $end - $body || count($elements) > 10000) {
                return null;
            }
            $elements[] = ['id' => $id['value'], 'start' => $body, 'end' => $body + $length];
            $start = $body + $length;
        }

        return $elements;
    }

    private static function audioWebm(string $data): bool
    {
        $top = self::ebmlElements($data, 0, strlen($data), [0x18538067]);
        if ($top === null) {
            return false;
        }
        $headerOk = false;
        $trackTables = 0;
        $audio = 0;
        foreach ($top as $element) {
            if ($element['id'] === 0x1A45DFA3) {
                $header = self::ebmlElements($data, $element['start'], $element['end']);
                foreach ($header ?? [] as $field) {
                    if ($field['id'] === 0x4282 && substr($data, $field['start'], $field['end'] - $field['start']) === 'webm') {
                        $headerOk = true;
                    }
                }
            }
            if ($element['id'] !== 0x18538067) {
                continue;
            }
            $segment = self::ebmlElements($data, $element['start'], $element['end'], [0x1F43B675]);
            if ($segment === null) {
                return false;
            }
            foreach ($segment as $table) {
                if ($table['id'] !== 0x1654AE6B) {
                    continue;
                }
                $trackTables++;
                $tracks = self::ebmlElements($data, $table['start'], $table['end']);
                if ($tracks === null) {
                    return false;
                }
                foreach ($tracks as $track) {
                    if ($track['id'] !== 0xAE) {
                        continue;
                    }
                    $fields = self::ebmlElements($data, $track['start'], $track['end']);
                    if ($fields === null) {
                        return false;
                    }
                    $types = [];
                    $codecs = [];
                    foreach ($fields as $field) {
                        $value = substr($data, $field['start'], $field['end'] - $field['start']);
                        if ($field['id'] === 0x83) {
                            $types[] = ltrim($value, "\0");
                        }
                        if ($field['id'] === 0x86) {
                            $codecs[] = $value;
                        }
                    }
                    if ($types !== ["\x02"] || count($codecs) !== 1 || ! in_array($codecs[0], ['A_OPUS', 'A_VORBIS'], true)) {
                        return false;
                    }
                    $audio++;
                }
            }
        }

        return $headerOk && $trackTables === 1 && $audio > 0;
    }
}
