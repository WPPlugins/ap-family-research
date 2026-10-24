# BWD local patch to the vendored Freemius SDK

**Base SDK:** Freemius WordPress SDK **2.13.5**, as issued by Freemius. **Marker: `2.13.5`,
unchanged.**

## What is patched

Six unguarded `count( $this->_plans )` calls in `includes/class-freemius.php` get `is_array()`
guards. On PHP 8 multisite, network activation reaches them with `_plans === false`, which is a
fatal TypeError. Nothing else differs from the Freemius release.

## Rule

Keep the marker equal to the Freemius base version and record the base here. Never bump the
marker for a local patch: compare the SDK by content, never by its version string.
