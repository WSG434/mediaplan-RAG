<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Command\ArchiveFile\ArchiveFileCommand;
use App\Application\Command\ArchiveFile\ArchiveFileHandler;
use App\Application\Command\RestoreFile\RestoreFileCommand;
use App\Application\Command\RestoreFile\RestoreFileHandler;
use App\Application\Command\DeleteFile\DeleteFileCommand;
use App\Application\Command\DeleteFile\DeleteFileHandler;
use App\Application\Command\RetryFile\RetryFileCommand;
use App\Application\Command\RetryFile\RetryFileHandler;
use App\Application\Command\UploadFile\DuplicateFileException;
use App\Application\Command\UploadFile\UploadFileCommand;
use App\Application\Command\UploadFile\UploadFileHandler;
use App\Application\Query\GetFileDetail\GetFileDetailHandler;
use App\Application\Query\GetFileDetail\GetFileDetailQuery;
use App\Repository\MediaFileRepository;
use App\Service\CacheService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/files')]
final class FileController extends AbstractController
{
    public function __construct(
        private readonly MediaFileRepository $repository,
        private readonly UploadFileHandler $uploadHandler,
        private readonly RetryFileHandler $retryHandler,
        private readonly DeleteFileHandler $deleteHandler,
        private readonly ArchiveFileHandler $archiveHandler,
        private readonly RestoreFileHandler $restoreHandler,
        private readonly GetFileDetailHandler $fileDetailHandler,
        private readonly CacheService $cache,
    ) {}

    #[Route('', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if ($file === null) {
            return $this->json(['error' => 'No file uploaded'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $id = ($this->uploadHandler)(new UploadFileCommand(
                filePath: $file->getPathname(),
                originalName: $file->getClientOriginalName(),
                mimeType: $file->getMimeType() ?? 'application/octet-stream',
            ));
        } catch (DuplicateFileException $e) {
            return $this->json(['error' => 'Duplicate file', 'id' => $e->existingId], Response::HTTP_CONFLICT);
        }

        return $this->json(['id' => $id], Response::HTTP_ACCEPTED);
    }

    #[Route('', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(array_map(
            static fn ($f) => [
                'id'          => $f->getId(),
                'name'        => $f->getName(),
                'project'     => $f->getProject(),
                'status'      => $f->getStatus()->value,
                'rows_count'  => $f->getRowsCount(),
                'columns'     => $f->getColumns(),
                'uploaded_at' => $f->getUploadedAt()->toIso8601String(),
            ],
            $this->repository->findAllOrderedByDate(),
        ));
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request): JsonResponse
    {
        try {
            $dto = ($this->fileDetailHandler)(new GetFileDetailQuery(
                fileId: $id,
                page:   max(1, (int) $request->query->get('page', 1)),
                limit:  max(1, min(200, (int) $request->query->get('limit', 50))),
            ));
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json([
            'id'                 => $dto->id,
            'name'               => $dto->name,
            'project'            => $dto->project,
            'status'             => $dto->status,
            'columns'            => $dto->columns,
            'rows_count'         => $dto->rowsCount,
            'success_rows_count' => $dto->successRowsCount,
            'failed_rows_count'  => $dto->failedRowsCount,
            'uploaded_at'        => $dto->uploadedAt,
            'rows'               => $dto->rows,
            'page'               => $dto->page,
            'limit'              => $dto->limit,
        ]);
    }

    #[Route('/{id}/retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(int $id): JsonResponse
    {
        try {
            ($this->retryHandler)(new RetryFileCommand($id));
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        }

        return $this->json(['id' => $id]);
    }

    #[Route('/{id}/archive', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function archive(int $id): JsonResponse
    {
        try {
            ($this->archiveHandler)(new ArchiveFileCommand($id));
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['id' => $id]);
    }

    #[Route('/{id}/restore', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function restore(int $id): JsonResponse
    {
        try {
            ($this->restoreHandler)(new RestoreFileCommand($id));
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['id' => $id]);
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        try {
            ($this->deleteHandler)(new DeleteFileCommand($id));
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/status', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function status(int $id): JsonResponse
    {
        $status = $this->cache->getFileStatus($id);

        if ($status === null) {
            $file = $this->repository->find($id);
            if ($file === null) {
                return $this->json(['error' => 'Not found'], Response::HTTP_NOT_FOUND);
            }
            $status = $file->getStatus()->value;
        }

        return $this->json(['status' => $status]);
    }
}
