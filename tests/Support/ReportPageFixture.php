<?php

declare(strict_types=1);

return static function (string $id) use ($teachingPost): \Psr\Http\Message\ResponseInterface {
    $path = '/sis/report-studio/' . $id . '/';
    $run = $teachingPost($path . 'run/', ['offset' => 0]);
    $page = json_decode((string) $run->getBody(), true, flags: JSON_THROW_ON_ERROR);
    return $teachingPost($path . 'export/', ['offset' => 0, 'export_revision' => $page['export_revision']]);
};
