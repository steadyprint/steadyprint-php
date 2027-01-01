# Steadyprint for PHP

The PHP client for [Steadyprint](https://steadyprint.eu), an API that turns HTML into PDF: ordinary PDF,
PDF/A for archives, PDF/UA for accessibility, and Factur-X, ZUGFeRD and XRechnung e-invoices. It has no
dependencies.

**Not on Packagist yet.** When it is, this installs it:

```
composer require steadyprint/steadyprint
```

You need a key from the [developer portal](https://developers.steadyprint.eu). Keep it on a server: whoever has it
uses your plan.

## HTML to PDF

PHP 8.1 or newer, with the curl extension.

```php
use Steadyprint\Steadyprint;

$steadyprint = new Steadyprint(getenv('STEADYPRINT_KEY'));

$result = $steadyprint->render('<h1>Hello</h1>', variant: 'a-2b');
file_put_contents('hello.pdf', $result->pdf);
```

## An e-invoice: Factur-X, ZUGFeRD or XRechnung

```php
$result = $steadyprint->renderInvoice($html, $xml, profile: 'en16931');
```

## An accessible PDF

```php
$result = $steadyprint->render($html, variant: 'ua-1');
echo $result->accessibility->verdict;                  // passed, check or failed
foreach ($result->accessibility->findings as $finding) {
    echo $finding->check, ' ', $finding->count;        // alt 3
}
```

With `strict: true`, a document that lacks what PDF/UA requires is an exception and not a PDF:

```php
use Steadyprint\SteadyprintException;

try {
    $steadyprint->render($html, variant: 'ua-1', strict: true);
} catch (SteadyprintException $failure) {
    echo $failure->status, ' ', $failure->getMessage();
}
```


## Good to know

- Images, fonts and styles must be inside the HTML. The service fetches nothing.
- `variant` is a PDF/A or PDF/UA standard, such as `a-2b` or `ua-1`; `version` is for an ordinary PDF. Use one of them.
- The XML of an invoice is carried as it is, and not checked. Its profile is `en16931` unless you name another.
- A 429 or 503 is sent again, twice unless you say otherwise.

[Getting started](https://steadyprint.eu/getting-started/) · [E-invoices](https://steadyprint.eu/factur-x-zugferd/) ·
[Accessible PDF](https://steadyprint.eu/accessible-pdf/)

## Licence

[MIT](LICENSE)
