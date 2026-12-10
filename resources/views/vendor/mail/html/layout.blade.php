@props(['preheader' => null])
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ brand_name() }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 620px) {
.wrapper { padding: 16px 8px 28px !important; }
.container, .footer { width: 100% !important; }
.header { padding: 18px 24px !important; }
.content-cell { padding: 30px 24px 28px !important; }
.footer-cell { padding: 22px 16px 0 !important; }
h1 { font-size: 23px !important; }
.dash-value { font-size: 17px !important; white-space: normal !important; }
.button-cell, .button { display: block !important; width: 100% !important; text-align: center !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>
@if ($preheader)
<div class="preheader" style="display: none; max-height: 0; max-width: 0; overflow: hidden; opacity: 0; mso-hide: all; font-size: 1px; line-height: 1px; color: #F4F6F5;">{{ $preheader }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
@endif
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="container" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="card">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>
</table>
{!! $footer ?? '' !!}
</td>
</tr>
</table>
</body>
</html>
