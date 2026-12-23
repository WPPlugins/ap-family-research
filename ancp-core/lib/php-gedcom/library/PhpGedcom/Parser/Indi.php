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
class Indi extends \AncestorPress\Vendor\PhpGedcom\Parser\Component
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

        $indi = new \AncestorPress\Vendor\PhpGedcom\Record\Indi();
        $indi->setId($identifier);

        $parser->getGedcom()->addIndi($indi);

        $parser->forward();

        while (!$parser->eof()) {
            $record = $parser->getCurrentLineRecord();

            if(isset($record[1])){

                $recordType = strtoupper(trim($record[1] ?? ''));
                $currentDepth = (int) $record[0];

                if ($currentDepth <= $depth) {
                    $parser->back();
                    break;
                }

                switch ($recordType) {
                    case 'NAME':
                        $name = \AncestorPress\Vendor\PhpGedcom\Parser\Indi\Name::parse($parser);
                        $indi->addName($name);
                        break;
                    case 'ALIA':
                        $indi->addAlia($parser->normalizeIdentifier($record[2]));
                        break;
                    case 'SEX':
                        if(isset($record[2])){
                            $indi->setSex(trim($record[2] ?? ''));
                        }
                        break;
                    case 'RIN':
                        $indi->setRin(trim($record[2] ?? ''));
                        break;
                    case 'RESN':
                        $indi->setResn(trim($record[2] ?? ''));
                        break;
                    case 'RFN':
                        $indi->setRfn(trim($record[2] ?? ''));
                        break;
                    case 'AFN':
                        $indi->setAfn(trim($record[2] ?? ''));
                        break;
                    case 'CHAN':
                        $chan = \AncestorPress\Vendor\PhpGedcom\Parser\Chan::parse($parser);
                        $indi->setChan($chan);
                        break;
                    case 'FAMS':
                        $fams = \AncestorPress\Vendor\PhpGedcom\Parser\Indi\Fams::parse($parser);
                        if ($fams) {
                            $indi->addFams($fams);
                        }
                        break;
                    case 'FAMC':
                        $famc = \AncestorPress\Vendor\PhpGedcom\Parser\Indi\Famc::parse($parser);
                        if ($famc) {
                            $indi->addFamc($famc);
                        }
                        break;
                    case 'ASSO':
                        $asso = \AncestorPress\Vendor\PhpGedcom\Parser\Indi\Asso::parse($parser);
                        $indi->addAsso($asso);
                        break;
                    case 'ANCI':
                        $indi->addAnci($parser->normalizeIdentifier($record[2]));
                        break;
                    case 'DESI':
                        $indi->addDesi($parser->normalizeIdentifier($record[2]));
                        break;
                    case 'SUBM':
                        $indi->addSubm($parser->normalizeIdentifier($record[2]));
                        break;
                    case 'REFN':
                        $ref = \AncestorPress\Vendor\PhpGedcom\Parser\Refn::parse($parser);
                        $indi->addRefn($ref);
                        break;
                    case 'BAPL':
                    case 'CONL':
                    case 'ENDL':
                    case 'SLGC':
                        $className = ucfirst(strtolower($recordType));
                        $class = '\\AncestorPress\Vendor\PhpGedcom\\Parser\\Indi\\' . $className;

                        $lds = $class::parse($parser);
                        $indi->{'set' . $recordType}($lds);
                        break;
                    case 'OBJE':
                        $obje = \AncestorPress\Vendor\PhpGedcom\Parser\ObjeRef::parse($parser);
                        $indi->addObje($obje);
                        break;
                    case 'NOTE':
                        $note = \AncestorPress\Vendor\PhpGedcom\Parser\NoteRef::parse($parser);
                        if ($note) {
                            $indi->addNote($note);
                        }
                        break;
                    case 'SOUR':
                        $sour = \AncestorPress\Vendor\PhpGedcom\Parser\SourRef::parse($parser);
                        $indi->addSour($sour);
                        break;
                    case 'ADOP':
                    case 'BIRT':
                    case 'BAPM':
                    case 'BARM':
                    case 'BASM':
                    case 'BLES':
                    case 'BURI':
                    case 'CENS':
                    case 'CHR':
                    case 'CHRA':
                    case 'CONF':
                    case 'CREM':
                    case 'DEAT':
                    case 'EMIG':
                    case 'FCOM':
                    case 'GRAD':
                    case 'IMMI':
                    case 'NATU':
                    case 'ORDN':
                    case 'RETI':
                    case 'PROB':
                    case 'WILL':
                    case 'EVEN':
                        $className = ucfirst(strtolower($recordType));
                        $class = '\\AncestorPress\Vendor\PhpGedcom\\Parser\\Indi\\' . $className;

                        $event = $class::parse($parser);
                        $indi->addEven($event);
                        break;
                    case 'CAST':
                    case 'DSCR':
                    case 'EDUC':
                    case 'IDNO':
                    case 'NATI':
                    case 'NCHI':
                    case 'NMR':
                    case 'OCCU':
                    case 'PROP':
                    case 'RELI':
                    case 'RESI':
                    case 'SSN':
                    case 'TITL':
                        $className = ucfirst(strtolower($recordType));
                        $class = '\\AncestorPress\Vendor\PhpGedcom\\Parser\\Indi\\' . $className;

                        $att = $class::parse($parser);
                        $indi->addAttr($att);
                        break;
                    default:
                        // Custom event/fact tags are underscore-prefixed (e.g.
                        // FTM/Ancestry `_MILT` Military Service, `_DEG`, `_ELEC`,
                        // `_MDCL`). They are real facts other programs export, with
                        // the same DATE/PLAC/NOTE/value shape as an EVEN, so parse
                        // them as a generic event and keep the raw tag as the type
                        // (the consumer maps it to a label). Without this they hit
                        // logUnhandledRecord and were dropped entirely. `_HID` is a
                        // GensDataPro privacy flag handled elsewhere, not a fact.
                        if (0 === strpos($recordType, '_') && '_HID' !== $recordType) {
                            $event = \AncestorPress\Vendor\PhpGedcom\Parser\Indi\Even::parse($parser);
                            if (is_object($event)) {
                                // A custom tag whose value is a bare xref pointer
                                // (e.g. FTM `_PHOTO @M3260@`, `_ALBUM @A1@`) is a
                                // media/link DESIGNATION, not a life-event fact -
                                // the pointed-at OBJE record is imported via the
                                // person's own OBJE link. Routing it as an event
                                // leaked the raw pointer onto the profile ("Photo
                                // @M3260@"). Drop it when the only value is a
                                // pointer and it carries no date or place.
                                $desc = trim((string) $event->getDesc());
                                $isPointerOnly = (bool) preg_match('/^@[^@]+@$/', $desc)
                                    && '' === (string) $event->getDate()
                                    && null === $event->getPlac();
                                if (!$isPointerOnly) {
                                    if ('' === (string) $event->getType()) {
                                        $event->setType($recordType);
                                    }
                                    $indi->addEven($event);
                                }
                            }
                            break;
                        }
                        $parser->logUnhandledRecord(get_class() . ' @ ' . __LINE__);
                }
            }

            $parser->forward();
        }

        return $indi;
    }
}
