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

namespace AncestorPress\Vendor\PhpGedcom\Parser\Fam;

/**
 *
 *
 */
class Even extends \AncestorPress\Vendor\PhpGedcom\Parser\Component
{

    /**
     *
     *
     */
    public static function parse(\AncestorPress\Vendor\PhpGedcom\Parser $parser)
    {
        $record = $parser->getCurrentLineRecord();
        $depth = (int) $record[0];

        $even = new \AncestorPress\Vendor\PhpGedcom\Record\Fam\Even();

        if (isset($record[1]) && strtoupper(trim($record[1] ?? '')) != 'EVEN') {
            $even->setType(trim($record[1] ?? ''));
        }

        $parser->forward();

        while (!$parser->eof()) {
            $record = $parser->getCurrentLineRecord();
            $recordType = strtoupper(trim($record[1] ?? ''));
            $currentDepth = (int) $record[0];

            if ($currentDepth <= $depth) {
                $parser->back();
                break;
            }

            switch ($recordType) {
                case 'TYPE':
                    $even->setType(trim($record[2] ?? ''));
                    break;
                case 'DATE':
                    $even->setDate(trim($record[2] ?? ''));
                    break;
                case 'PLAC':
                    $plac = \AncestorPress\Vendor\PhpGedcom\Parser\Indi\Even\Plac::parse($parser);
                    $even->setPlac($plac);
                    break;
                case 'ADDR':
                    $addr = \AncestorPress\Vendor\PhpGedcom\Parser\Addr::parse($parser);
                    $even->setAddr($addr);
                    break;
                case 'PHON':
                    $phone = \AncestorPress\Vendor\PhpGedcom\Parser\Phon::parse($parser);
                    $even->addPhone($phone);
                    break;
                case 'CAUS':
                    $even->setCaus(trim($record[2] ?? ''));
                    break;
                case 'AGE':
                    $even->setAge(trim($record[2] ?? ''));
                    break;
                case 'AGNC':
                    $even->setAgnc(trim($record[2] ?? ''));
                    break;
                case 'HUSB':
                    $husb = \AncestorPress\Vendor\PhpGedcom\Parser\Fam\Even\Husb::parse($parser);
                    $even->setHusb($husb);
                    break;
                case 'WIFE':
                    $wife = \AncestorPress\Vendor\PhpGedcom\Parser\Fam\Even\Wife::parse($parser);
                    $even->setWife($wife);
                    break;
                case 'SOUR':
                    $sour = \AncestorPress\Vendor\PhpGedcom\Parser\SourRef::parse($parser);
                    $even->addSour($sour);
                    break;
                case 'OBJE':
                    $obje = \AncestorPress\Vendor\PhpGedcom\Parser\ObjeRef::parse($parser);
                    $even->addObje($obje);
                    break;
                case 'NOTE':
                    $note = \AncestorPress\Vendor\PhpGedcom\Parser\NoteRef::parse($parser);
                    if ($note) {
                        $even->addNote($note);
                    }
                    break;
                default:
                    $parser->logUnhandledRecord(get_class() . ' @ ' . __LINE__);
            }

            $parser->forward();
        }

        return $even;
    }
}
