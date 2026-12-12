<?php
/**
 * @var array $items
 * @var int $total
 * @var int $pages
 * @var int $current_page
 * @var string|null $data_inicial
 * @var string|null $data_final
 * @var array $indicadores
 */
?>
<?php ob_start(); ?>

<style>
    .nps-report-indicator {
        min-height: 9.5rem;
        height: 100%;
        border: 0;
        border-radius: 1.25rem;
        box-shadow: 0 0.35rem 1.25rem rgba(32, 54, 74, 0.07);
    }
    .nps-report-indicator-label {
        color: #78838d;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }
    .nps-report-indicator-value {
        color: #203648;
        font-size: 1.8rem;
        font-weight: 700;
    }
</style>

<div class="row mb-4">
    <div class="col-12">
        <div class="nps-page-header">
            <div>
                <h2 class="mb-1">Relatórios</h2>
                <p class="text-muted mb-0">
                    <?= empty($data_inicial) && empty($data_final)
                        ? 'Pesquisas respondidas no mês atual'
                        : 'Pesquisas respondidas no período filtrado' ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?php echo App\Core\Router::baseUrl('/relatorios/pendentes'); ?>" class="btn btn-outline-primary">
                    Ver pesquisas não respondidas
                </a>
                <a href="<?php echo App\Core\Router::baseUrl('/relatorios/erros'); ?>" class="btn btn-outline-danger">
                    Ver e-mails com erro
                </a>
            </div>
        </div>
    </div>
</div>

<section class="mb-4" aria-label="Indicadores de pesquisas">
    <div class="row g-3">
        <?php foreach ([
            ['enviadas', 'Pesquisas enviadas', '#fff1c9'],
            ['respondidas', 'Pesquisas respondidas', '#d7eafb'],
            ['promotoras', 'Pesquisas promotoras', '#d4eee8'],
            ['neutras', 'Pesquisas neutras', '#fff3d4'],
            ['detratoras', 'Pesquisas detratoras', '#f9deda']
        ] as [$chave, $rotulo, $cor]): ?>
            <div class="col-sm-6 col-xl">
                <article class="card nps-report-indicator" style="background-color: <?= $cor ?>">
                    <div class="card-body p-4 d-flex flex-column justify-content-between">
                        <span class="nps-report-indicator-label"><?= $rotulo ?></span>
                        <span class="nps-report-indicator-value"><?= number_format($indicadores[$chave], 0, ',', '.') ?></span>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-body">
                <form method="GET" action="<?php echo App\Core\Router::baseUrl('/relatorios'); ?>" class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label for="data_inicial" class="form-label">Data inicial</label>
                        <input type="date" class="form-control" id="data_inicial" name="data_inicial" value="<?= App\Core\View::escape($data_inicial ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="data_final" class="form-label">Data final</label>
                        <input type="date" class="form-control" id="data_final" name="data_final" value="<?= App\Core\View::escape($data_final ?? '') ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end gap-2 nps-filter-actions">
                        <button type="submit" class="btn btn-primary">Filtrar</button>
                        <a href="<?php echo App\Core\Router::baseUrl('/relatorios'); ?>" class="btn btn-outline-secondary">Limpar</a>
                    </div>
                </form>

                <div class="d-flex justify-content-between align-items-center mb-3 nps-section-meta">
                    <span class="text-muted">Total de registros: <?= $total ?></span>
                    <span class="text-muted">20 registros por página</span>
                </div>

                <div class="nps-table-hint">Deslize a tabela horizontalmente para visualizar todas as colunas.</div>
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Cliente</th>
                                <th>Número OS</th>
                                <th>Veículo</th>
                                <th>Nota NPS</th>
                                <th>Data Importação</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($items)): ?>
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo App\Core\Router::baseUrl('/relatorios/' . $item['id']); ?>" class="fw-semibold text-decoration-none">
                                                <?= $item['id'] ?>
                                            </a>
                                        </td>
                                        <td><?= App\Core\View::escape($item['nome_cliente']) ?></td>
                                        <td><?= App\Core\View::escape($item['numero_os']) ?></td>
                                        <td><?= App\Core\View::escape($item['modelo_veiculo']) ?></td>
                                        <td>
                                            <?php if ($item['nota_nps'] !== null): ?>
                                                <span class="badge bg-<?= $item['nota_nps'] >= 9 ? 'success' : ($item['nota_nps'] >= 7 ? 'warning text-dark' : 'danger') ?>">
                                                    <?= number_format((float) $item['nota_nps'] * 10, 1, ',', '.') ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= date('d/m/Y H:i', strtotime($item['data_importacao'])) ?></td>
                                        <td class="nps-mobile-stack">
                                            <a href="<?php echo App\Core\Router::baseUrl('/relatorios/' . $item['id']); ?>" class="btn btn-sm btn-outline-primary">
                                                Ver respostas
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">Nenhum registro encontrado para o filtro informado.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($pages > 1): ?>
                    <?php
                    $queryBase = [];
                    if (!empty($data_inicial)) {
                        $queryBase['data_inicial'] = $data_inicial;
                    }
                    if (!empty($data_final)) {
                        $queryBase['data_final'] = $data_final;
                    }
                    ?>
                    <nav>
                        <ul class="pagination justify-content-center">
                            <?php if ($current_page > 1): ?>
                                <?php $prevQuery = http_build_query(array_merge($queryBase, ['page' => $current_page - 1])); ?>
                                <li class="page-item"><a class="page-link" href="?<?= $prevQuery ?>">Anterior</a></li>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $pages; $i++): ?>
                                <?php $pageQuery = http_build_query(array_merge($queryBase, ['page' => $i])); ?>
                                <li class="page-item <?= $i === $current_page ? 'active' : '' ?>">
                                    <a class="page-link" href="?<?= $pageQuery ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <?php if ($current_page < $pages): ?>
                                <?php $nextQuery = http_build_query(array_merge($queryBase, ['page' => $current_page + 1])); ?>
                                <li class="page-item"><a class="page-link" href="?<?= $nextQuery ?>">Próxima</a></li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
$title = 'Relatórios';
require __DIR__ . '/../layouts/admin.php';
?>
