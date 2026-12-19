export type ImportStatus =
    | 'uploaded'
    | 'validating'
    | 'validated'
    | 'committing'
    | 'completed'
    | 'failed'
    | 'cancelled';

export type ImportBatchSummary = {
    id: number;
    original_filename: string;
    status: ImportStatus;
    status_label: string;
    processing: boolean;
    total_rows: number;
    error_rows: number;
    created_count: number;
    updated_count: number;
    unchanged_count: number;
    created_by: string | null;
    created_at: string | null;
    committed_at: string | null;
};

export type ImportField = {
    key: string;
    section: string;
    label: string;
    required: boolean;
    help: string;
};

export type RowMessage = { field: string | null; message: string };

export type ImportRowView = {
    row_number: number;
    action: 'create' | 'update' | 'unchanged' | 'skip' | null;
    employee_code: string | null;
    name: string;
    errors: RowMessage[];
    warnings: RowMessage[];
    changes: Record<string, [unknown, unknown]>;
    employee_id: number | null;
};
