<?php

namespace App\Contracts;

use App\Services\RadaDecreeHtmlFetcher as RadaDecreeHtmlFetcherService;
use Illuminate\Container\Attributes\Bind;

#[Bind(RadaDecreeHtmlFetcherService::class)]
interface RadaDecreeHtmlFetcher extends DecreeHtmlFetcher {}
