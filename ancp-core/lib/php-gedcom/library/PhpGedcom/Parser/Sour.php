<?php

/**
 * php-gedcom
 *
 * php-gedcom is a library for parsing, manipulating, importing and exporting
 * GEDCOM 5.5 files in PHP 5.3+.
 *
 * @author          Kristopher Wilson <kristopherwilson@gmail.com>
 * @copyright       Copyright (c) 2010-2013, Kristopher Wilson
 * @package         php-gedcom
 * @license         MIT
 * @link            http://github.com/mrkrstphr/php-gedcom
 */

namespace AncestorPress\Vendor\PhpGedcom\Parser;

/**
 *
 *
 */
class Sour extends \AncestorPress\Vendor\PhpGedcom\Parser\Component
{

    /**
     *
     *
     */
    public static function parse(\AncestorPress\Vendor\PhpGedcom\Parser $parser)
    {
        $record = $parser->getCurrentLineRecord();
        $identifier = $parser->normalizeIdentifier($record[1]);
        $depth = (int) $record[0];

        $sour = new \AncestorPress\Vendor\PhpGedcom\Record\Sour();
        $sour->setSour($identifier);

        $parser->getGedcom()->addSour($sour);

        $parser->forward();

        while (!$parser->eof()) {
            $record = $parser->getCurrentLineRecord();
            $currentDepth = (int) $record[0];
            $recordType = strtoupper(trim($record[1] ?? ''));

            if ($currentDepth <= $depth) {
                $parser->back();
                break;
            }

            switch ($recordType) {
                case 'TITL':
                    $sour->setTitl($parser->parseMultilineRecord());
                    break;
                case 'RIN':
                    $sour->setRin(trim($record[2] ?? ''));
                    break;
                case 'AUTH':
                    $sour->setAuth($parser->parseMultilineRecord());
                    break;
                case 'TEXT':
                    $sour->setText($parser->parseMultilineRecord());
                    break;
                case 'PUBL':
                    $sour->setPubl($parser->parseMultilineRecord());
                    break;
                case 'ABBR':
                    $sour->setAbbr(trim($record[2] ?? ''));
                    break;
                case 'REPO':
                    $sour->setRepo(\AncestorPress\Vendor\PhpGedcom\Parser\RepoRef::parse($parser));
                    break;
                case 'NOTE':
                    $note = \AncestorPress\Vendor\PhpGedcom\Parser\NoteRef::parse($parser);
                    if ($note) {
                        $sour->addNote($note);
                    }
                    break;
                case 'DATA':
                    $sour->setData(\AncestorPress\Vendor\PhpGedcom\Parser\Sour\Data::parse($parser));
                    break;
                case 'OBJE':
                    $obje = \AncestorPress\Vendor\PhpGedcom\Parser\ObjeRef::parse($parser);
                    $sour->addObje($obje);
                    break;
                case 'REFN':
                    $refn = \AncestorPress\Vendor\PhpGedcom\Parser\Refn::parse($parser);
                    $sour->addRefn($refn);
                    break;
                case 'CHAN':
                    $chan = \AncestorPress\Vendor\PhpGedcom\Parser\Chan::parse($parser);
                    $sour->setChan($chan);
                    break;
                default:
                    $parser->logUnhandledRecord(get_class() . ' @ ' . __LINE__);
            }

            $parser->forward();
        }

        return $sour;
    }
}
