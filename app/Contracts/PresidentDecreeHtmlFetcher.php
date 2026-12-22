<?php

namespace App\Contracts;

use App\Services\PresidentDecreeHtmlFetcher as PresidentDecreeHtmlFetcherService;
use Illuminate\Container\Attributes\Bind;

#[Bind(PresidentDecreeHtmlFetcherService::class)]
interface PresidentDecreeHtmlFetcher extends DecreeHtmlFetcher {}
