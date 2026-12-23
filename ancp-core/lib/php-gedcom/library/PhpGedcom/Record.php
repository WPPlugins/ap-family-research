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

namespace AncestorPress\Vendor\PhpGedcom;

/**
 *
 */
abstract class Record
{
    /**
     *
     */
    public function __call($method, $args)
    {
        if (substr($method, 0, 3) == 'add') {
            $arr = strtolower(substr($method, 3));

            if (!property_exists($this, '_' . $arr) || !is_array($this->{'_' . $arr})) {
                // Unknown/custom GEDCOM tag - skip it rather than aborting the whole
                // import (see the set() branch below for the full rationale).
                return $this;
            }

            if (!is_array($args) || !isset($args[0])) {
                // Malformed/empty record (e.g. an Ancestry "SOUR" citation with no
                // pointer value) - skip it rather than aborting the whole import.
                return $this;
            }

            if (is_object($args[0])) {
                // Type safety?
            }

            $this->{'_' . $arr}[] = $args[0];

            return $this;
        } elseif (substr($method, 0, 3) == 'set') {
            $arr = strtolower(substr($method, 3));

            if (!property_exists($this, '_' . $arr)) {
                // Unknown/custom GEDCOM tag. Real-world files (Ancestry.com, GensDataPro
                // and many other programs) carry vendor-specific tags this library does
                // not model. Skip the tag instead of throwing - previously a single
                // unrecognised tag aborted the entire import with "Could not parse the
                // GEDCOM file". The tag's data is simply not imported.
                return $this;
            }

            if (!is_array($args) || !isset($args[0])) {
                // Malformed/empty record (e.g. an Ancestry "SOUR" citation with no
                // pointer value, which threw "Incorrect arguments to setSour") - skip
                // it rather than aborting the whole import.
                return $this;
            }

            if (is_object($args[0])) {
                // Type safety?
            }

            $this->{'_' . $arr} = $args[0];

            return $this;
        } elseif (substr($method, 0, 3) == 'get') {
            $arr = strtolower(substr($method, 3));

            if (!property_exists($this, '_' . $arr)) {
                throw new \Exception('Unknown ' . get_class($this) . '::' . $arr); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- third-party library; exception messages are not HTML output.
            }

            return $this->{'_' . $arr};
        } else {
            throw new \Exception('Unknown method called: ' . $method); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- third-party library; exception messages are not HTML output.
        }
    }

    /**
     *
     */
    public function __set($var, $val)
    {
        // this class does not have any public vars
        throw new \Exception('Undefined property ' . get_class() . '::' . $var); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- third-party library; exception messages are not HTML output.
    }

    /**
     * Checks if this GEDCOM object has the provided attribute (ie, if the provided
     * attribute exists below the current object in its tree).
     *
     * @param string $var The name of the attribute
     * @return bool True if this object has the provided attribute
     */
    public function hasAttribute($var)
    {
        return property_exists($this, '_' . $var) || property_Exists($this, $var);
    }
}
