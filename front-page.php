<?php

/**
 * The template for displaying the front page.
 *
 * WordPress uses front-page.php for the front page whichever mode is set in
 * Settings > Reading. Only a static front page has a page for PageController;
 * a "latest posts" front page is the posts index, rendered as index.php does.
 *
 * @package PressGang
 */

use PressGang\Controllers\PageController;
use PressGang\Controllers\PostsController;

PressGang\PressGang::render(
	controller: \is_page() ? PageController::class : PostsController::class,
	twig: \is_page() ? 'front-page.twig' : null,
);
