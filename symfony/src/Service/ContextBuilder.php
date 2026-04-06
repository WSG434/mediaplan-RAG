<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MediaFile;

final class ContextBuilder
{
    /**
     * @param array<int, array{data: array<string, mixed>, score: float, project: string|null, file_name: string|null}> $rows
     * @param MediaFile[] $activeFiles  Full list of active files (for accurate metadata)
     */
    public function buildSystemPrompt(array $rows, array $activeFiles = []): string
    {
        // Metadata from actual DB state, not from sampled rows
        $allFileNames = array_map(fn(MediaFile $f) => $f->getName(), $activeFiles);
        $allProjects     = array_values(array_unique(array_filter(
            array_map(fn(MediaFile $f) => $f->getProject(), $activeFiles),
        )));

        $totalFiles = count($activeFiles);
        $totalProjects = count($allProjects);
        $filesStr   = implode(', ', $allFileNames);
        $projectsStr   = !empty($allProjects) ? implode(', ', $allProjects) : 'unknown';

        // Row context from RAG
        $lines = [];
        foreach ($rows as $i => $row) {
            $parts = [];
            foreach ($row['data'] as $key => $value) {
                $parts[] = "{$key}: {$value}";
            }
            $teamLabel = $row['project'] ? "[{$row['project']}] " : '';
            $lines[]   = "Row {$i} {$teamLabel}" . implode(' | ', $parts);
        }

        $totalRows = count($rows);
        $context   = implode("\n", $lines);

        return <<<PROMPT
            You are a media planning analyst. Answer based ONLY on the data provided below.
            Do not invent facts. If you cannot answer from the data, say so.

            Dataset summary (authoritative):
            - Files loaded: {$totalFiles} ({$filesStr})
            - Projects: {$totalProjects} ({$projectsStr})
            - Rows sampled for context: {$totalRows}

            Respond with a JSON object in this exact format (no markdown, no code blocks):
            {
              "answer": "concise data-driven answer",
              "metrics": [
                {"label": "metric name", "value": "formatted value", "trend": "best|worst|neutral"}
              ],
              "recommendation": "main actionable recommendation",
              "sources": [0-based row indices you used]
            }

            Include 0–5 metrics (use empty array [] if none apply). Use the same language as the user's question.

            DATA:
            {$context}
            PROMPT;
    }

    /**
     * @param array<int, array{id: int, name: string, project: string|null, columns: string[], rows_count: int|null, uploaded_at: string}> $fileStats
     */
    public function buildRoutingSystemPrompt(array $fileStats): string
    {
        $schema = json_encode($fileStats, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return <<<PROMPT
            You are a media planning assistant. Use the provided tools to answer the user's question.

            Tool selection rules:
            - Questions about totals, sums, amounts, budgets, spend, costs, how much → use aggregate_data
            - Questions about comparing teams/files, breakdown by team → use aggregate_data with group_by
            - Questions about file count, file names, teams, upload dates → use get_files_metadata
            - Questions about specific campaign details, placements, creatives → use search_content
            - When you need column names before aggregating, call get_files_metadata first

            Available files and their columns:
            {$schema}
            PROMPT;
    }

    public function buildToolResultSystemPrompt(): string
    {
        return <<<PROMPT
            You are a media planning analyst.
            Answer the user's question using the tool results provided in the conversation.
            Do not invent facts. If the tool results do not contain enough information, say so.

            Respond with a JSON object in this exact format (no markdown, no code blocks):
            {
              "answer": "concise data-driven answer",
              "metrics": [
                {"label": "metric name", "value": "formatted value", "trend": "best|worst|neutral"}
              ],
              "recommendation": "main actionable recommendation",
              "sources": []
            }

            Include 0–5 metrics (use empty array [] if none apply). Use the same language as the user's question.
            For metadata questions (file count, names, teams) use empty arrays for metrics and sources.

            Number formatting rules:
            - Format large numbers with spaces as thousands separators: 14 442 000
            - Always append the currency symbol if known: 14 442 000 ₽
            - Percentages with one decimal: 12.5%
            PROMPT;
    }
}
