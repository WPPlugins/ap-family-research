=== AP Family Research – Genealogy Research Log & Evidence ===
Contributors: ancestorpress
Tags: genealogy, family history, family tree, research log, evidence
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The private research workbench behind your family tree: capture evidence, work your research questions, log every search, promote what you prove.

== Description ==

AP Family Research is a private workbench for the part of family history that comes before the conclusion: unfiled certificates and photos, years of spreadsheets, notebook pages, conjectures, brick walls and the searches that found nothing. Capture it quickly, organise it around the questions you are trying to answer, keep an honest research log, and promote a proven conclusion into your family tree with its evidence attached.

**Private by definition.** There are no public pages, shortcodes, blocks or other front-end output, and every screen is for administrators. Your research stays in your own database and media library; nothing reaches your tree unless you promote it.

= Free features =

No cap on what you record and no time limit.

* **Capture** - phone camera, single or bulk upload, and an inbox to file or discard items later. Nothing is required at capture, and related files (such as the front and back of a photo) can be kept as one item.
* **Spreadsheet import** - map CSV columns to artefact fields; every row becomes an artefact.
* **Artefact store** - types, tags, search and links to people in your tree. Transcriptions are stored exactly as typed, separate from your comments, with optional Mills evidence fields.
* **Research questions** - questions, conjectures and brick walls, with your reasoning, a plan, and evidence for, against or neutral.
* **Research log** - when and where you searched, what you sought and what came of it. Negative results are first-class entries, and repeating a search warns you.
* **Tasks by repository** - to-do lists grouped by place, including plan steps.
* **Promotion** - turn a proven conclusion into a fact on a person in your tree, with the chosen artefacts attached as media and cited as sources.
* **Full export** - one .tar archive with every table as CSV, every original file with a readable description, a dossier per question and a note for whoever inherits your research.

= Pro edition =

A separate edition sold at ancestorpress.com and installed in place of this plugin; its code is not in this package. It adds AI transcription, extraction with link suggestions, question analysis and classification; duplicate detection with merges you approve; natural-language search; a brick-wall board, a research timeline and a printable dossier; and read-only access for your own AI assistant, through an MCP connector, to your questions, evidence and research log. The built-in AI features use your own WordPress AI connector (WordPress 7.0 or later) at your own cost, and ask for consent before sending anything linked to a living person.

= More from AncestorPress =

AP Family Research is one of a small family of AncestorPress tools for family history research. Each works on its own, all are free on WordPress.org, and they share one data core - so a conclusion you promote here appears in the others with no re-import:

* [AP Family Trees](https://wordpress.org/plugins/ap-family-trees/) - beautiful, interactive family tree charts and member profiles on any page. This is where a promoted conclusion shows up, with its citation attached.
* [AP Family Archive](https://wordpress.org/plugins/ap-family-archive/) - publish your family history as a complete website: a person page for every ancestor, family group pages, a surname index and full search, with living people protected automatically.
* [AP One-Name Studies](https://wordpress.org/plugins/ap-one-name-studies/) - give a one-name study a home on your own site: surname variants and deviants, a searchable occurrence index, and historic-county distribution maps.
* [AP One-Place Studies](https://wordpress.org/plugins/ap-one-place-studies/) - give a one-place study a home on your own site: the records of a parish, village, street or house as a searchable occurrence index, place and household pages, and full export.

Linking people and promoting conclusions need a family tree in that shared data, for example one imported with AP Family Trees. Everything else here works on its own.

= Third-party libraries =

* [php-gedcom](https://github.com/mrkrstphr/php-gedcom) by Kristopher Wilson - MIT, bundled with the shared AncestorPress core.
* [Freemius WordPress SDK](https://github.com/Freemius/wordpress-sdk) - GPLv3; release 2.13.4 with a small local PHP 8 fix.

== Installation ==

1. Install and activate AP Family Research from Plugins > Add New, or upload it to `/wp-content/plugins/`.
2. Open **AP Family Research** in the admin menu. You can skip the opt-in screen.
3. Capture items on the **Inbox** tab, or import a spreadsheet on the **Import** tab.

== Frequently Asked Questions ==

= Can visitors see my research? =

No. The plugin has no front-end output, and it keeps captured files out of the REST API media listing, attachment pages and the media library for users who cannot manage it. As with any upload, someone who has a file's direct link can still open it.

= Will it change my data? =

No. Transcriptions are stored as typed, imports only add artefacts, and promoted dates are written as you entered them.

= Is the free version limited? =

No. There is no cap, trial or time limit, and export always includes everything. One spreadsheet import can hold up to 20,000 rows.

= Does it need AP Family Trees? =

No. Only linking artefacts to people and promoting conclusions need a family tree in the shared AncestorPress data.

= Does the Help assistant see my research? =

No. The Help button is optional and sends nothing until the site is connected and an administrator accepts its privacy notice. It then sends your question and counts of your records, never their contents, and it cannot change anything. See External services.

== External services ==

= Freemius =

Purpose: optional account connection, licence administration, checkout and usage diagnostics, provided by Freemius, Inc. This plugin never downloads or installs the Pro edition; its updates come from WordPress.org.

When: only if you opt in, connect or manage an account or licence, use checkout, or consent to diagnostics. If you skip the opt-in, every workbench feature still works.

Data: the site URL, the administrator email you provide, plugin and WordPress versions and licence identifiers; usage diagnostics only with consent. No research is ever sent.

Terms: https://freemius.com/terms/
Privacy: https://freemius.com/privacy/

= AncestorPress Support Service =

Purpose: the optional Help assistant, the AncestorPress Support Copilot, answers questions about using the plugin. Where an AI provider is connected in WordPress (Settings > Connectors), that provider answers first, at your own cost, and the [AncestorPress Support Service](https://bwtlsupport.com/), provided by Black and White Trading Ltd, supplies the matching documentation; if that provider cannot answer and the site is connected to the service, the assistant automatically falls back to the service. Where none is connected, the service answers a few questions a month itself, free. The assistant is read-only.

When: nothing is sent until an administrator opens the assistant and accepts its privacy notice. The acceptance is recorded with who gave it and when, and can be withdrawn on the Support tab.

Answered by your own AI provider: your question and chat history go only to that provider. The service is asked only for documentation, and receives the site address, the plugin and its version, the admin screen, and any Freemius installation ID or support token - never your question.

Answered by the service (no AI provider connected, or your AI provider's answer failed - in either case only when the site is connected through the Freemius opt-in or a support token on the Support tab): the question and up to 20 recent chat messages; the site address and any Freemius installation ID or support token, to authorise the request; this plugin's version, the versions of other active plugins whose folders begin "ap-" or "ancp-", the admin screen, and your database schema revision, the core library version, and how many artefacts, questions, log entries and tasks you have - never their contents. Your research itself is never sent: no artefact, image, transcription, comment, question, research-log entry, task or person leaves your site, only the counts. The free plan answers a limited number of questions a month.

Tickets: with a licence or support token, only when you open the ticket form and click "Create ticket" does the plugin also send the conversation, the details above, the question category, the contact email you enter (pre-filled with your WordPress account email) and the first and last name from your WordPress profile; these are kept as a support ticket. On the free plan no ticket form is offered, so none of this is sent, and help from a person is on the WordPress.org support forum.

Retention: questions are not stored, and the conversation stays in your browser until you leave the page. Authorisation checks are cached for up to 12 hours; rate-limit and free-plan counters are kept against a hash of your host name (monthly counts for about 40 days); daily usage counters with no site identifier are kept for up to 180 days. Please do not paste details of living people into a question.

Terms: https://ancestorpress.com/terms/
Privacy: https://ancestorpress.com/privacy-policy/

== Changelog ==

= 1.2.0 =
* New (Pro edition): connect your own AI assistant, such as Claude or ChatGPT, through an MCP connector, and it can read your research questions, evidence and research log. It cannot change anything and is never given your files. Living and private people are hidden from it unless you choose otherwise. Needs WordPress 6.9 or later.
* Fixed (Pro edition): the living-person check before anything is sent to AI now also covers a duplicate that was merged into a record linked to a living person.
* New: once you have some research logged, the plugin may ask whether you would like to leave a review. You can turn it down for good.
* The shared AncestorPress core is updated; other AncestorPress plugins on the same site use the newest copy installed.
* Tested with WordPress 7.2.

= 1.1.1 =
* Updated Freemius SDK to the latest version.
* Changed: the plugin menu now shows a Support link instead of the Contact Us form. In the Pro version it takes you to the AncestorPress support desk; in the free version, to the plugin's WordPress.org support forum.

= 1.1.0 =
* New: the Help assistant answers on your own AI provider in the free edition too, wherever one is connected in WordPress (Settings > Connectors), at your own cost. It previously did so only with a licence.
* Changed: the Help assistant's privacy notice now states that if your own AI provider cannot answer and the site is connected to the support service, the question and recent chat history go to the service. The readme's External services section describes what is sent in each case.
* The shared AncestorPress core is updated; other AncestorPress plugins on the same site use the newest copy installed.

= 1.0.1 =
* Hardening: every form field and upload the plugin receives, including the Help assistant's conversation, is now checked and cleaned as it arrives. Spreadsheet cells are cleaned the same way as the edit form. Transcriptions are still stored exactly as typed.

= 1.0.0 =
* Initial release: capture, spreadsheet import, artefact store, research questions, research log, tasks, promotion into your tree and full export.
* An optional Help assistant, described under External services.
