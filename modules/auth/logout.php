<?php
// modules/auth/logout.php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

cerrarSesion();
redirect('login.php');