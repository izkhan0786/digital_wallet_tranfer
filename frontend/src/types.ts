export interface User {
  id: number;
  name: string;
  email: string;
  role: 'customer' | 'admin';
}

export interface Beneficiary {
  id: number;
  name: string;
  email: string;
  nickname: string | null;
}

export interface Wallet {
  id: number;
  balance: string;
  held_balance: string;
  currency: string;
  instant_limit: string;
  daily_limit: string;
  beneficiaries: Beneficiary[];
}

export interface Transfer {
  id: number;
  sender: {
    id: number;
    name: string | null;
    email: string | null;
  };
  receiver: {
    id: number;
    name: string | null;
    email: string | null;
  };
  amount: string;
  currency: string;
  status: 'completed' | 'pending' | 'cancelled' | 'expired';
  expires_at: string | null;
  approved_at: string | null;
  cancelled_at: string | null;
  created_at: string | null;
}

export interface PaginatedResponse<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface CaptchaChallenge {
  captcha_id: string;
  question: string;
}
