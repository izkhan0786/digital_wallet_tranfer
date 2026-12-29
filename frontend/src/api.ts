import type { CaptchaChallenge, PaginatedResponse, Transfer, User, Wallet } from './types';

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? 'http://127.0.0.1:8000/api';

export class ApiError extends Error {
  status: number;
  captchaRequired?: boolean;
  captcha?: CaptchaChallenge;
  errors?: Record<string, string[]>;

  constructor(
    message: string,
    status: number,
    extra?: {
      captchaRequired?: boolean;
      captcha?: CaptchaChallenge;
      errors?: Record<string, string[]>;
    }
  ) {
    super(message);
    this.status = status;
    this.captchaRequired = extra?.captchaRequired;
    this.captcha = extra?.captcha;
    this.errors = extra?.errors;
  }
}

async function request<T>(
  path: string,
  options: RequestInit = {},
  token?: string | null
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    ...(options.headers as Record<string, string> | undefined),
  };

  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  const response = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers,
  });

  const body = await response.json().catch(() => ({}));

  if (!response.ok) {
    const firstFieldError = body?.errors
      ? Object.values(body.errors as Record<string, string[]>)[0]?.[0]
      : undefined;

    throw new ApiError(
      firstFieldError || body?.message || 'Request failed.',
      response.status,
      {
        captchaRequired: Boolean(body?.captcha_required),
        captcha: body?.captcha,
        errors: body?.errors,
      }
    );
  }

  return body as T;
}

export async function login(payload: {
  email: string;
  password: string;
  captcha_id?: string;
  captcha_answer?: string;
}): Promise<{ token: string; user: User }> {
  const res = await request<{ data: { token: string; user: User } }>('/login', {
    method: 'POST',
    body: JSON.stringify(payload),
  });
  return res.data;
}

export async function fetchWallet(token: string): Promise<Wallet> {
  const res = await request<{ data: Wallet }>('/wallet', { method: 'GET' }, token);
  return res.data;
}

export async function fetchTransfers(
  token: string,
  status: string,
  page: number
): Promise<PaginatedResponse<Transfer>> {
  const params = new URLSearchParams({ page: String(page), per_page: '10' });
  if (status) {
    params.set('status', status);
  }
  return request<PaginatedResponse<Transfer>>(`/transfers?${params.toString()}`, { method: 'GET' }, token);
}

export async function createTransfer(
  token: string,
  payload: { beneficiary_user_id: number; amount: string },
  idempotencyKey: string
): Promise<Transfer> {
  const res = await request<{ data: Transfer }>(
    '/transfers',
    {
      method: 'POST',
      headers: { 'Idempotency-Key': idempotencyKey },
      body: JSON.stringify(payload),
    },
    token
  );
  return res.data;
}

export async function cancelTransfer(token: string, transferId: number): Promise<Transfer> {
  const res = await request<{ data: Transfer }>(
    `/transfers/${transferId}/cancel`,
    { method: 'POST' },
    token
  );
  return res.data;
}

export async function fetchAdminPendingTransfers(
  token: string,
  page: number
): Promise<PaginatedResponse<Transfer>> {
  return request<PaginatedResponse<Transfer>>(
    `/admin/transfers/pending?page=${page}&per_page=15`,
    { method: 'GET' },
    token
  );
}

export async function approveAdminTransfer(token: string, transferId: number): Promise<Transfer> {
  const res = await request<{ data: Transfer }>(
    `/admin/transfers/${transferId}/approve`,
    { method: 'PATCH' },
    token
  );
  return res.data;
}
