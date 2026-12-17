.. include:: ../Includes.txt


.. _howtos:

=======
How Tos
=======

.. _extensionupdate:

Monitoring an extension update
==============================

TODO


.. _pagespeed:

Page Speed
==========

TODO


.. _sslcheck:

SSL validation and expiration check
===================================

TODO


.. _cvemonitoring:

Monitoring known vulnerabilities (CVE)
======================================

The extension reports *which packages are installed*; the matching against the CVE data
happens in Zabbix. That split keeps the monitored site free of any outgoing connection,
of the ``composer`` binary and of ``exec()``, which are typically unavailable on managed
hosting.

Import the template ``Resources/Private/ZabbixTemplate/zabbix-7/composer-security.yaml``
(`view <https://github.com/WapplerSystems/zabbix_client/blob/release/v14/Resources/Private/ZabbixTemplate/zabbix-7/composer-security.yaml>`__,
`download <https://raw.githubusercontent.com/WapplerSystems/zabbix_client/release/v14/Resources/Private/ZabbixTemplate/zabbix-7/composer-security.yaml>`__;
the ``.json`` next to it has identical content) and assign
:guilabel:`TYPO3 Composer Security` to the host in addition to the general TYPO3 template.
Only ``{$TYPO3_CLIENT_KEY}`` has to be set, the remaining macros have working defaults.

How it works
------------

#. The item ``typo3.composer.packages`` fetches the inventory from
   :ref:`GetComposerPackages <items_getcomposerpackages>` once per hour.
#. The dependent item ``typo3.composer.audit`` runs a JavaScript step that asks the
   Packagist advisory API for all packages of the inventory. That is the database
   ``composer audit`` uses: besides the GitHub advisory database it holds the advisories
   from ``FriendsOfPHP/security-advisories`` and those published only in a package's own
   GitHub repository. The step matches their ``affectedVersions`` against the installed
   versions; every hit carries CVE id, severity, title and link.
#. The same step sends the inventory to the OSV API, which matches the versions itself,
   and adds the OSV findings Packagist does not know. They are joined on the GitHub
   advisory id and the CVE. OSV answers with ids only, so these findings have the
   severity ``unknown``.
#. Dependent items split the result into counters per severity plus a readable list in
   ``typo3.composer.audit.list``. The triggers work on the counters.
#. Further counters separate findings in TYPO3 extensions
   (``typo3.composer.audit.extensions``) from those in other packages
   (``typo3.composer.audit.other``). The TYPO3 core is left out, because
   ``HasSecurityUpdate`` of the TYPO3 template reports it; set
   ``{$TYPO3_AUDIT_INCLUDE_CORE}`` to ``1`` to include it.
#. Every finding is marked by where its fix is: ``in major`` (an update within the
   installed major helps), ``major upgrade`` (the fixed release is in a later major),
   ``no fix`` or ``unknown``. ``typo3.composer.audit.major_upgrade`` counts the second
   kind and has a trigger of its own.

The check needs two HTTP requests per run and takes well under a second for a typical
installation. That is not an accident: JavaScript preprocessing in Zabbix is limited to
ten seconds, which rules out asking the vulnerability database for each finding
separately.

Requirements
------------

The Zabbix server or proxy needs outgoing HTTPS to ``api.osv.dev`` and
``packagist.org``. Package names and versions of the monitored sites are transmitted to
OSV in the process; Packagist only receives the package names.

Packages from private repositories are unknown to both services. They produce no hit,
but they are not covered either.


.. _outdatedmonitoring:

Monitoring outdated packages
============================

Import ``Resources/Private/ZabbixTemplate/zabbix-7/composer-updates.yaml``
(`download <https://raw.githubusercontent.com/WapplerSystems/zabbix_client/release/v14/Resources/Private/ZabbixTemplate/zabbix-7/composer-updates.yaml>`__;
the ``.json`` next to it has identical content) and assign
:guilabel:`TYPO3 Composer Updates` to the host. It calls
:ref:`GetPackagistOutdated <items_getpackagistoutdated>` every six hours, once for TYPO3
extensions and once for other packages, and reports for each scope:

*  updates within the installed major,
*  majors without a release for ``{$TYPO3_PACKAGIST_STALE_DAYS}`` days (default 365)
   while a newer major exists,
*  packages marked as abandoned,
*  newer majors, as information without a trigger,
*  packages Packagist did not answer for, so that a partial outage is not taken for an
   up-to-date installation.

Unlike the vulnerability check, this one runs on the TYPO3 server: it needs outgoing
HTTPS to ``repo.packagist.org`` there, but no composer binary.

Accepting a finding
-------------------

``{$TYPO3_AUDIT_IGNORE}`` takes a comma separated list of CVE, GHSA or PKSA ids that should be
ignored, for instance for a vulnerability in a transitive dependency that is not
reachable in the installation.

When the check itself fails
---------------------------

A failing check must not look like a clean result. If OSV or Packagist cannot be
reached, the audit item reports only an error and the severity counters keep their last
value, which the trigger :guilabel:`composer security audit failed` reports separately.
So a broken check is visible as a broken check, never as an all-clear.


.. _combining:

Combining with other systems
============================




