<?php

declare(strict_types=1);

namespace App\Application\Query\GetFileDetail;

use App\Repository\MediaFileRepository;
use App\Repository\MediaRowRepository;

final class GetFileDetailHandler
{
    public function __construct(
        private readonly MediaFileRepository $fileRepository,
        private readonly MediaRowRepository $rowRepository,
    ) {}

    public function __invoke(GetFileDetailQuery $query): FileDetailDto
    {
        $file = $this->fileRepository->find($query->fileId);
        if ($file === null) {
            throw new \DomainException('File not found');
        }

        $limit  = max(1, min(200, $query->limit));
        $page   = max(1, $query->page);
        $offset = ($page - 1) * $limit;

        $rows = $this->rowRepository->findDataByFile($file, $limit, $offset);

        return new FileDetailDto(
            id:               $file->getId(),
            name:             $file->getName(),
            project:          $file->getProject(),
            status:           $file->getStatus()->value,
            columns:          $file->getColumns() ?? [],
            rowsCount:        $file->getRowsCount(),
            successRowsCount: $file->getSuccessRowsCount(),
            failedRowsCount:  $file->getFailedRowsCount(),
            uploadedAt:       $file->getUploadedAt()->toIso8601String(),
            rows:             $rows,
            page:             $page,
            limit:            $limit,
        );
    }
}
