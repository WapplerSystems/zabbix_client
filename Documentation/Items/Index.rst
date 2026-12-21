.. include:: ../Includes.txt


.. _items:

=====
Items
=====

This extension supports ...


.. _items_getcomposerpackages:

GetComposerPackages
===================

Returns the installed composer packages with their versions, so that an external system
can match them against a vulnerability database. The data comes from the composer runtime
API, so neither the ``composer`` binary nor ``exec()`` is required.

.. code-block:: none

   https://example.org/zabbixclient/?operation=GetComposerPackages

Parameters
----------

.. t3-field-list-table::
 :header-rows: 1

 - :Parameter:
     Parameter
   :Default:
     Default
   :Description:
     Description

 - :Parameter:
     includeDev
   :Default:
     0
   :Description:
     Also report packages that are only required for development.

 - :Parameter:
     types
   :Default:
     *(empty)*
   :Description:
     Comma separated list of composer package types to restrict the result to,
     for example ``typo3-cms-extension,typo3-cms-framework``.

Result
------

.. code-block:: json

   {
     "status": true,
     "value": {
       "count": 99,
       "packages": {"typo3/cms-core": "13.4.16", "guzzlehttp/guzzle": "7.11.0"},
       "types": {"typo3/cms-core": "typo3-cms-framework", "guzzlehttp/guzzle": "library"},
       "unresolved": {"apache-solr-for-typo3/solr": "dev-main"},
       "root": "acme/website",
       "generated": 1758450000
     }
   }

``packages`` contains every package with a comparable release version, ``count`` is its
size. ``types`` holds the composer package type of each of them, so a consumer can tell
TYPO3 extensions (``typo3-cms-extension``) and the core (``typo3-cms-framework``) from
other libraries. Four groups are deliberately left out of it:

*  The root package, which is the project itself and not a published package.
*  Replaced and provided virtual packages, which have no code and no version.
*  Packages required only for development, unless ``includeDev`` is set.
*  Packages installed from a branch, for example ``dev-main`` or ``13.4.x-dev``. These
   are reported in ``unresolved`` instead.

The last group matters for the vulnerability match. A branch name is not a comparable
version, and a vulnerability database that cannot parse it reports *every* advisory of
that package as a hit. Reporting such packages separately keeps them visible without
turning them into permanent false alarms.

A leading ``v`` is stripped from versions, so ``v13.4.16`` and ``13.4.16`` are reported
the same way.

If the installation does not provide the composer runtime API, the operation returns
``{"status": false, "value": "Composer runtime API not available"}``.


.. _items_composer_commands:

GetComposerAudit, GetComposerOutdated, GetComposerVersion
=========================================================

These operations run the ``composer`` binary on every call, so the result is current at
the moment Zabbix asks. They need ``proc_open()`` and a composer executable on the server.

.. code-block:: none

   https://example.org/zabbixclient/?operation=GetComposerAudit
   https://example.org/zabbixclient/?operation=GetComposerOutdated
   https://example.org/zabbixclient/?operation=GetComposerVersion

The web server environment differs from a shell, and the operations compensate for it:

*  ``HOME`` is often not set, and composer refuses to start without ``HOME`` or
   ``COMPOSER_HOME``. The home directory of the system user is set instead, so the global
   composer cache and ``auth.json`` are shared with the shell; if it is not writable,
   ``var/composer`` is used as ``COMPOSER_HOME``. If ``~/.config/composer`` exists, it is
   set as ``COMPOSER_HOME`` explicitly: composer only picks that directory when ``XDG_*``
   variables are set, as in an SSH session, and would otherwise miss its ``auth.json``.
*  ``PHP_BINARY`` points to php-fpm or php-cgi. Composer is started with the PHP CLI of
   the same version (``php85``, ``php8.5``, ``php85.bin.cli`` or ``php``), or with the
   path set as ``program.php`` in the extension configuration. ``/usr/local/bin`` and
   ``/usr/bin`` are searched before ``PHP_BINDIR``, and every candidate must report the
   ``cli`` SAPI: on Hetzner managed hosting ``PHP_BINDIR`` is ``/home/httpd/cgi-bin``,
   whose ``php85`` is a CGI wrapper that answers with a security alert.
*  The composer binary is looked up in ``vendor/composer/composer``, ``composer.phar`` in
   the project root, ``~/bin``,
   ``/usr/local/bin`` and ``/usr/bin``, or taken from ``program.composer``.
*  PHP notices go to stderr, so deprecation warnings of an older composer on a newer PHP
   do not corrupt the JSON output.

``GetComposerAudit`` and ``GetComposerOutdated`` accept a ``timeout`` parameter in
seconds (default 50, at most 300). ``composer outdated`` queries every configured repository and
typically takes 10 to 30 seconds — set the timeout of the Zabbix item accordingly and
query it no more than once a day. ``composer audit`` takes well under a second.

``GetComposerOutdated`` accepts ``direct`` (default ``1``): only packages required in
``composer.json`` are reported.

Results
-------

.. code-block:: json

   {"status": true, "value": {
     "vulnerabilities": 1,
     "advisories": [{"package": "enshrined/svg-sanitize", "cve": "CVE-2026-107380",
       "title": "…", "affectedVersions": "<=0.22.0", "link": "https://github.com/advisories/…"}],
     "abandonedCount": 0, "abandoned": []
   }}

.. code-block:: json

   {"status": true, "value": {
     "outdatedCount": 3, "majorCount": 1, "minorCount": 1, "patchCount": 1, "direct": true,
     "packages": [{"package": "georgringer/news", "version": "14.0.3", "latest": "14.1.2",
       "status": "semver-safe-update", "level": "minor", "abandoned": false}]
   }}

.. code-block:: json

   {"status": true, "value": {
     "version": "2.5.5", "latest": "2.10.3", "updateAvailable": true,
     "binary": "/usr/bin/composer", "php": "/usr/bin/php85"
   }}

``updateAvailable`` is ``null`` when getcomposer.org could not be reached. Packages
installed from a branch get an empty ``level``.

When composer cannot run, the operations return ``status: false`` with the reason, for
example ``Cannot run composer audit: composer audit returned no JSON (exit code 1): The
HOME or COMPOSER_HOME environment variable must be set …``. A failed check must never be
read as a clean result.


.. _items_getpackagistoutdated:

GetPackagistOutdated
====================

Reports outdated TYPO3 extensions and libraries from the Packagist metadata. It needs
neither ``proc_open()`` nor a composer binary on the server, only outgoing HTTPS to
``repo.packagist.org``. The installed versions come from the composer runtime data, as
in ``GetComposerPackages``.

.. code-block:: none

   https://example.org/zabbixclient/?operation=GetPackagistOutdated&scope=extensions
   https://example.org/zabbixclient/?operation=GetPackagistOutdated&scope=other

Updates are judged within the **installed major**. Many extensions maintain several
majors for the same TYPO3 version (EXT:container 3.x and 4.x on TYPO3 13), so a newer
major alone is no update; it is reported in ``newerMajor`` for information. Below 1.0
every minor counts as a major of its own, as composer treats ``^0.5``.

A major is reported as ``staleMajor`` when a newer major exists and the installed one
has had no release for ``staleDays`` days. The default of 365 days follows the release
history of the 200 most installed TYPO3 extensions: a release gap of more than a year
within a maintained major occurs in only about 6 % of the gaps, while three quarters of
the superseded majors never get a release again.

The answers of Packagist are cached for 24 hours in the cache
``zabbixclient_packagist``. Set ``packagist.repositoryUrl`` in the extension
configuration to use a mirror.

Parameters
----------

.. t3-field-list-table::
 :header-rows: 1

 - :Parameter:
     Parameter
   :Default:
     Default
   :Description:
     Description

 - :Parameter:
     scope
   :Default:
     all
   :Description:
     ``extensions`` (packages of type ``typo3-cms-extension``), ``other``
     (everything else) or ``all``.

 - :Parameter:
     includeCore
   :Default:
     0
   :Description:
     Also check the TYPO3 core packages. They are left out because
     ``HasUpdate`` and ``HasSecurityUpdate`` already report them.

 - :Parameter:
     includeDev
   :Default:
     0
   :Description:
     Also check packages that are only required for development.

 - :Parameter:
     staleDays
   :Default:
     365
   :Description:
     Days without a release before a superseded major counts as no longer
     maintained.

Result
------

.. code-block:: json

   {"status": true, "value": {
     "scope": "extensions", "staleDays": 365, "checked": 42,
     "outdatedCount": 2, "patchCount": 1, "minorCount": 1,
     "newerMajorCount": 3, "abandonedCount": 0, "staleMajorCount": 1,
     "packages": [{"package": "b13/container", "type": "typo3-cms-extension",
       "version": "3.2.1", "latestInMajor": "3.2.4", "level": "patch",
       "newerMajor": "4.1.3", "lastReleaseInMajor": 1780272000, "staleMajor": false,
       "abandoned": false, "replacement": null}],
     "notOnPackagist": ["acme/sitepackage"], "failedCount": 0, "failed": {}, "unresolved": {}
   }}

``packages`` lists every package with an update in its major, a newer major or the
abandoned flag. ``notOnPackagist`` are private or path packages that cannot be checked,
``failed`` are packages whose metadata could not be fetched; they count as unchecked,
never as current, and ``failedCount`` counts them so that a monitoring system can alert
on an incomplete result. If Packagist answers none of the first eight requests, or the
requests take longer than 30 seconds in total, the remaining packages are not requested and
are listed in ``failed`` as well, so the operation stays within the item timeout. When no
package at all could be fetched, the operation returns ``status: false``.

Vulnerabilities are not checked by this operation: the template
``TYPO3 Composer Security`` matches the result of ``GetComposerPackages`` against the
advisory databases.

.. _items_script_execution:

HasScriptExecutionInPublicDirs, GetScriptFilesInPublicDirs
==========================================================

TYPO3 writes to ``typo3temp/`` and ``fileadmin/``. If the web server executes PHP there,
every file written through any vulnerability becomes a web shell. Uploaded ``.php``
files are blocked by ``fileDenyPattern``, but that does not help when another bug writes
the file. The install tool's server response check only covers double extensions such as
``.php.wrong``, not plain ``.php`` files.

.. code-block:: none

   https://example.org/zabbixclient/?operation=HasScriptExecutionInPublicDirs
   https://example.org/zabbixclient/?operation=GetScriptFilesInPublicDirs

``HasScriptExecutionInPublicDirs`` creates a folder ``_zbx<random>.tmp`` in
``typo3temp/assets`` and in the fileadmin directory, with a text file as control and a PHP
file that only prints a random token. Both are requested over HTTP from the host Zabbix
called (or the ``url`` parameter, which must point to a configured site, see
:ref:`items_site_urls`), then the folder is removed again. Per location the result
is ``executed``, ``blocked``, ``unreachable`` (the control file could not be fetched, the
result is inconclusive) or ``skipped`` (directory not writable).

``GetScriptFilesInPublicDirs`` scans ``typo3temp`` and the root folders of all local file
storages inside the public directory for files ending in ``.php``, ``.php5``, ``.phtml``,
``.phar`` and similar, including double extensions such as ``shell.php.jpg``.
``typo3temp/var`` is skipped (code cache of non-composer installations). The scan stops
after 200 000 entries or 20 seconds and then reports ``truncated``.

Block script execution in these directories, for Apache in a ``.htaccess`` in each of them:

.. code-block:: apache

   <FilesMatch "\.(php[0-9]?|pht|phtml|phar)(\.|$)">
       Require all denied
   </FilesMatch>

and for nginx:

.. code-block:: nginx

   location ~* ^/(typo3temp|fileadmin)/.*\.(php[0-9]?|pht|phtml|phar)(\.|$) {
       deny all;
   }

Results
-------

.. code-block:: json

   {"status": true, "value": {
     "executed": true, "executedIn": ["typo3temp"],
     "locations": {"typo3temp": "executed", "fileadmin": "blocked"}
   }}

.. code-block:: json

   {"status": true, "value": {
     "count": 1, "truncated": false, "roots": ["typo3temp", "fileadmin"],
     "files": [{"path": "typo3temp/tmp-addeba.php", "modified": "2026-09-29T23:12:26+02:00"}]
   }}

.. _items_site_urls:

URL parameters: GetResponseTime, GetRobotsTxtStatus, GetSitemapStatus, GetSSLCertificateExpiry
================================================================================================

These operations only request the sites of the installation.

*  Without ``url`` they use the base of the first site configuration (with
   ``/robots.txt`` or ``/sitemap.xml`` appended). A base without host (``/``) is
   completed with the host Zabbix called.
*  A ``url`` parameter must use ``http`` or ``https`` and point to a host that is
   configured as site base, base variant or language base (ports 80, 443 or the port
   of that base). Redirects are followed at most five times and only to such hosts.
*  ``GetSSLCertificateExpiry`` accepts ``domain`` as a plain host name of a configured
   site, without scheme, port or path. Without ``domain`` all site hosts are checked.
*  ``HasScriptExecutionInPublicDirs`` follows the same rules for ``url``.

Anything else is answered with ``"status": false`` and a message.

``GetDiskSpace`` reports the file system of the project path; a ``path`` parameter must
be an existing directory inside the project path.
