.. include:: ../Includes.txt


.. _troubleshooting:

===============
Troubleshooting
===============

.. _nodata:

I do not receive any data from my TYPO3 website
===============================================

Try to retrieve the JSON output with curl. The API key is only accepted in the
POST body, never in the query string:

.. code-block:: bash

   curl -X POST --data-urlencode 'key=<your-key>' \
     'https://<domain>/zabbixclient/?operation=GetTYPO3Version'



