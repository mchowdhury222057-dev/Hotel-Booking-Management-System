<?php
/**
 * Split-screen authentication shell (opening half). Expects:
 *   $authImage, $authImageAlt, $authHeadline, $authCopy
 * Close with includes/partials/auth-close.php
 */
$hideHeader = true;
$hideFooter = true;
require APP_ROOT . '/includes/header.php';
?>
<div class="grid min-h-[100svh] lg:grid-cols-[1.1fr_1fr]">
    <div class="relative isolate hidden overflow-hidden bg-spruce text-ivory lg:flex lg:flex-col lg:justify-between">
        <img src="<?= e(asset($authImage)) ?>" alt="<?= e($authImageAlt) ?>" class="absolute inset-0 -z-10 h-full w-full object-cover">
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-spruce/90 via-spruce/30 to-spruce/50"></div>
        <a href="<?= e(url('index.php')) ?>" class="flex items-baseline gap-3 p-10 xl:p-14">
            <span class="font-display text-[30px] leading-none">Aurelia</span>
            <span class="text-[10px] uppercase tracking-[0.32em] text-ivory/70">Grand</span>
        </a>
        <div class="p-10 xl:p-14">
            <p class="max-w-[14ch] font-display text-[56px] leading-[1] xl:text-[68px]"><?= e($authHeadline) ?></p>
            <p class="mt-6 max-w-[40ch] text-[16px] leading-relaxed text-ivory/75"><?= e($authCopy) ?></p>
        </div>
    </div>
    <div class="flex flex-col bg-ivory">
        <div class="flex items-center justify-between px-6 py-6 sm:px-10">
            <a href="<?= e(url('index.php')) ?>" class="flex items-baseline gap-3 lg:invisible">
                <span class="font-display text-[26px] leading-none">Aurelia</span>
                <span class="text-[10px] uppercase tracking-[0.32em] text-stone">Grand</span>
            </a>
            <a href="<?= e(url('index.php')) ?>" class="ag-link text-[13px] text-stone">Back to the hotel</a>
        </div>
        <div class="flex flex-1 items-center justify-center px-6 pb-16 pt-6 sm:px-10">
            <div class="w-full max-w-[440px]">
