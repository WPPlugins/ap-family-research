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

namespace AncestorPress\Vendor\PhpGedcom\Parser\Indi;

use AncestorPress\Vendor\PhpGedcom\Parser\Chan;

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

        $even = null;

        if (strtoupper(trim($record[1] ?? '')) != 'EVEN') {
            $className = '\\AncestorPress\Vendor\PhpGedcom\\Record\\Indi\\' . ucfirst(strtolower(trim($record[1] ?? '')));
            if (class_exists($className)) {
                $even = new $className();
            } else {
                // Custom/underscore fact tag with no dedicated record class
                // (e.g. FTM/Ancestry "_MILT" Military Service). Use the generic
                // Even record so the fact is still captured instead of fatalling
                // on an undefined class. setType() below records the raw tag.
                $even = new \AncestorPress\Vendor\PhpGedcom\Record\Indi\Even();
            }
        } else {
            $even = new \AncestorPress\Vendor\PhpGedcom\Record\Indi\Even();
        }

        if (isset($record[1]) && strtoupper(trim($record[1] ?? '')) != 'EVEN') {
            $even->setType(trim($record[1] ?? ''));
        }

        // Capture the value on the fact's own line (e.g. "1 EVEN Heart attack"
        // or "1 DEAT Heart attack"). FTM/Ancestry export a fact's Description
        // field here and the stock parser discarded it. "Y" is the GEDCOM
        // "event asserted, no detail" flag, not a description, so skip it.
        if (isset($record[2])) {
            $evenValue = trim($record[2] ?? '');
            if ($evenValue !== '' && strtoupper($evenValue) !== 'Y') {
                $even->setDesc($evenValue);
            }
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
                    $even->setAddr(\AncestorPress\Vendor\PhpGedcom\Parser\Addr::parse($parser));
                    break;
                case 'PHON':
                    $phone = \AncestorPress\Vendor\PhpGedcom\Parser\Phone::parse($parser);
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
                case 'CHAN':
                    $change = Chan::parse($parser);
                    $even->setChan($change);
                    break;
                default:
                    $self = get_called_class();
                    $method = 'parse' . $recordType;

                    if (method_exists($self, $method)) {
                        $self::$method($parser, $even);
                    } else {
                        $parser->logUnhandledRecord($self . ' @ ' . __LINE__);
                        $parser->skipToNextLevel($currentDepth);
                    }
            }

            $parser->forward();
        }

        return $even;
    }
}
