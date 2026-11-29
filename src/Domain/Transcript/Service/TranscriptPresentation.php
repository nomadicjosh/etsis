<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Transcript\ValueObject\TranscriptDesign;
use Domain\Transcript\ValueObject\TranscriptLayout;

use function Codefy\Framework\Helpers\trans;

/** Presentation applicability never changes the academic record or authorizes official release. */
final readonly class TranscriptPresentation
{
    public function __construct(private TranscriptLayoutCatalog $catalog)
    {
    }

    public function choices(array $scope, bool $official, bool $bothPurposes = false): array
    {
        return array_values(
            array_filter(
                $this->catalog->available(),
                static fn(TranscriptLayout $l): bool => ($bothPurposes || $l->purpose ===
                    ($scope["purpose"] ?? "academic")) &&
                    ($l->design === null ||
                        TranscriptDesign::applies(
                            $l->design["definition"],
                            $bothPurposes ? array_replace($scope, ['purpose' => $l->purpose]) : $scope,
                            $official,
                        )),
            ),
        );
    }

    public function select(
        array $scope,
        bool $official,
        ?string $code = null,
    ): TranscriptLayout {
        $choices = $this->choices($scope, $official);
        if ($code !== null) {
            foreach ($choices as $choice) {
                if ($choice->code === $code) {
                    $fresh = $this->catalog->get($code);
                    if (
                        $fresh->design !== null &&
                        !TranscriptDesign::applies(
                            $fresh->design["definition"],
                            $scope,
                            $official,
                        )
                    ) {
                        throw new ConcurrentModificationException();
                    }
                    return $fresh;
                }
            }
            throw new ValidationException([
                [
                    "field" => "layout_code",
                    "message" =>
                        "Choose a layout available for this academic level and copy type.",
                ],
            ]);
        }
        $defaults = array_values(
            array_filter(
                $choices,
                static fn(TranscriptLayout $l): bool => $l->design !== null &&
                    $l->design["definition"]["default"],
            ),
        );
        $specific = array_values(
            array_filter(
                $defaults,
                static fn(TranscriptLayout $l): bool => $l->design[
                    "definition"
                ]["levels"] !== [],
            ),
        );
        $defaults = $specific === [] ? $defaults : $specific;
        if (count($defaults) > 1) {
            throw new ConcurrentModificationException(
                trans("Resolve overlapping default transcript layouts."),
            );
        }
        if ($defaults !== []) {
            $fresh = $this->catalog->get($defaults[0]->code);
            if ($fresh->describe() !== $defaults[0]->describe()) {
                throw new ConcurrentModificationException();
            }
            return $fresh;
        }
        $fallback =
        ($scope["purpose"] ?? "academic") === "academic"
        ? $this->catalog->get()
        : $this->catalog->get("ceu-letter");
        foreach ($choices as $choice) {
            if ($choice->code === $fallback->code) {
                if (
                    $fallback->design !== null &&
                    !TranscriptDesign::applies(
                        $fallback->design["definition"],
                        $scope,
                        $official,
                    )
                ) {
                    throw new ConcurrentModificationException();
                }
                return $fallback;
            }
        }
        throw new ConcurrentModificationException(
            trans("Configure an applicable default transcript layout."),
        );
    }
}
