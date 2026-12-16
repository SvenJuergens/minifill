# MiniFill

TYPO3 extension: fetches missing files of local storages from one remote domain.

A local copy of a website usually has the database of the live system, but not
all of its files. MiniFill downloads a missing file from the live system at the
moment TYPO3 needs it and stores it in the local storage.

## Inspired by filefill

MiniFill owes its idea and its approach to the great extension
[filefill](https://github.com/IchHabRecht/filefill) by Nicole Hummel. Many
thanks for it!

MiniFill is a deliberately small variant for a single use case: one domain,
switched on or off. filefill can do a lot more. Use the original if you need
several sources in a row, placeholder images, static files, different settings
per storage, your own resource handlers or commands to remove fetched files.

The other difference is where the settings are kept. MiniFill has no fields in
the database, so importing a database dump from the live system does not change
them.

## Installation

```
composer require --dev svenjuergens/minifill
```

Install it as a development dependency. The live system has all files and does
not need the extension.

## Configuration

Go to **Settings > Extension Configuration > minifill**:

| Setting   | Purpose                                                                            |
|-----------|------------------------------------------------------------------------------------|
| `enabled` | Switches fetching on or off. Off by default.                                       |
| `domain`  | Address of the system that has the files. Without a scheme, `https://` is assumed. |

TYPO3 stores both values in `config/system/settings.php`. They can be set in
`config/system/additional.php` as well, for example for local systems only:

```php
if (getenv('IS_DDEV_PROJECT') === 'true') {
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['minifill'] = [
        'enabled' => true,
        'domain' => 'https://www.example.org',
    ];
}
```

While the extension is switched off or has no domain, it does not touch the
file handling of TYPO3 at all.

## How it works

The extension replaces the driver class for storages of the type "Local
filesystem". Before a file is accessed, the driver checks whether it exists.
If not, it is fetched from the same path on the configured domain.

* All public local storages are covered, there is no setting per storage.
  Files of non-public storages have no URL and cannot be fetched.
* Only files with a record in `sys_file` are requested. Processed images are
  not fetched, TYPO3 creates them again from the original.
* Fetching happens while a page is rendered. Pages from the cache do not
  trigger it, so clear the cache after deleting local files.
* A file that cannot be fetched stays missing. HTML answers for other file
  types, such as login or maintenance pages, are discarded.
* If the remote system is not reachable, no further files are requested until
  the next request.
* Nothing is fetched if the configured domain is the one the current request
  was sent to. A live system with the extension enabled does not ask itself.
* The scheduler task that updates the file index checks every indexed file and
  therefore downloads all missing ones.

Problems are written to the TYPO3 log: an unreachable system as a warning, a
missing file as a notice.

## Switching from filefill

1. Remove filefill: `composer remove ichhabrecht/filefill`
2. Install and configure MiniFill as described above.
3. Remove the fields `tx_filefill_*` with the database analyzer.

## License

GPL-2.0-or-later, like filefill.
