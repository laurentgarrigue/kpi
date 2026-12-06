<?php

namespace App\Pdf;

/**
 * A document that also accepts free text options (names to print, PDF_GOTENBERG.md § 7.2 INST-04): unlike the other
 * options, any printable text of 80 characters at most, read with PdfRequest::option().
 */
interface PdfTextOptions
{
    /** @return list<string> */
    public function textOptions(): array;
}
