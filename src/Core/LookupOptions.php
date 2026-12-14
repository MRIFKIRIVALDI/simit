<?php
namespace Simit\Core;

final class LookupOptions
{
    /** @return list<string> */
    public static function locations(): array
    {
        return ['Lab 1', 'Lab 2', 'Ruang Staf'];
    }

    /** @return list<string> */
    public static function deviceCategories(): array
    {
        return ['Jaringan', 'Komputer', 'Perlengkapan', 'Multimedia', 'Kelistrikan'];
    }
}
