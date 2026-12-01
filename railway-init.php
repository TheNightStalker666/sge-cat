<?php
declare(strict_types=1);

// Garante as tabelas referenciadas antes da rotina geral de instalação.
require_once __DIR__ . '/config/conexao.php';
require_once __DIR__ . '/banco/tabelas/instituicoes.php';
require_once __DIR__ . '/banco/tabelas/estoque.php';
