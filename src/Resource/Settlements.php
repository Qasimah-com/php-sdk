<?php

declare(strict_types=1);

namespace Qasimha\Resource;

use Qasimha\Http\RequestExecutor;
use Qasimha\Model\Page;
use Qasimha\Model\Settlement;
use Qasimha\Model\SettlementOverview;

final class Settlements
{
    public function __construct(private readonly RequestExecutor $executor)
    {
    }

    /**
     * @param array{page?: int|null, pageSize?: int|null} $params
     * @return Page<Settlement>
     */
    public function list(array $params = []): Page
    {
        $response = $this->executor->request('GET', '/merchant/settlements', [
            'page' => $params['page'] ?? null,
            'pageSize' => $params['pageSize'] ?? null,
        ]);

        return Page::fromArray(
            $response->dataArray(),
            Settlement::fromArray(...),
            $response->requestId,
            $response->replayed
        );
    }

    public function overview(): SettlementOverview
    {
        $response = $this->executor->request('GET', '/merchant/settlements/overview');

        return SettlementOverview::fromArray($response->dataArray(), $response->requestId, $response->replayed);
    }
}
