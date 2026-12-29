import { FormEvent, useCallback, useEffect, useState } from 'react';
import {
  ApiError,
  approveAdminTransfer,
  cancelTransfer,
  createTransfer,
  fetchAdminPendingTransfers,
  fetchTransfers,
  fetchWallet,
  login,
} from './api';
import type { CaptchaChallenge, Transfer, User, Wallet } from './types';

const TOKEN_KEY = 'wallet_jwt_token';
const USER_KEY = 'wallet_user';

export default function App() {
  const [token, setToken] = useState<string | null>(() => sessionStorage.getItem(TOKEN_KEY));
  const [user, setUser] = useState<User | null>(() => {
    const raw = sessionStorage.getItem(USER_KEY);
    return raw ? (JSON.parse(raw) as User) : null;
  });

  // Login state
  const [email, setEmail] = useState('ali@wallet.test');
  const [password, setPassword] = useState('Password123!');
  const [captcha, setCaptcha] = useState<CaptchaChallenge | null>(null);
  const [captchaAnswer, setCaptchaAnswer] = useState('');
  const [loginLoading, setLoginLoading] = useState(false);
  const [loginError, setLoginError] = useState<string | null>(null);

  // Customer wallet & transfers state
  const [wallet, setWallet] = useState<Wallet | null>(null);
  const [walletLoading, setWalletLoading] = useState(false);
  const [walletError, setWalletError] = useState<string | null>(null);

  const [beneficiaryId, setBeneficiaryId] = useState<string>('');
  const [amount, setAmount] = useState('');
  const [pendingIdempotencyKey, setPendingIdempotencyKey] = useState<string | null>(null);
  const [sendLoading, setSendLoading] = useState(false);
  const [sendError, setSendError] = useState<string | null>(null);
  const [sendSuccess, setSendSuccess] = useState<string | null>(null);

  const [transfers, setTransfers] = useState<Transfer[]>([]);
  const [statusFilter, setStatusFilter] = useState('');
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [transfersLoading, setTransfersLoading] = useState(false);
  const [transfersError, setTransfersError] = useState<string | null>(null);
  const [actionId, setActionId] = useState<number | null>(null);

  const handleLogout = useCallback(() => {
    sessionStorage.removeItem(TOKEN_KEY);
    sessionStorage.removeItem(USER_KEY);
    setToken(null);
    setUser(null);
    setWallet(null);
    setTransfers([]);
  }, []);

  const loadCustomerData = useCallback(async () => {
    if (!token || user?.role !== 'customer') return;
    setWalletLoading(true);
    setWalletError(null);
    try {
      const w = await fetchWallet(token);
      setWallet(w);
      if (w.beneficiaries.length > 0 && !beneficiaryId) {
        setBeneficiaryId(String(w.beneficiaries[0].id));
      }
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        handleLogout();
        return;
      }
      setWalletError(err instanceof Error ? err.message : 'Failed to load wallet.');
    } finally {
      setWalletLoading(false);
    }
  }, [token, user?.role, beneficiaryId, handleLogout]);

  const loadTransfers = useCallback(async () => {
    if (!token || !user) return;
    setTransfersLoading(true);
    setTransfersError(null);
    try {
      const res =
        user.role === 'admin'
          ? await fetchAdminPendingTransfers(token, page)
          : await fetchTransfers(token, statusFilter, page);
      setTransfers(res.data);
      setLastPage(res.meta.last_page);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        handleLogout();
        return;
      }
      setTransfersError(err instanceof Error ? err.message : 'Failed to load transfers.');
    } finally {
      setTransfersLoading(false);
    }
  }, [token, user, statusFilter, page, handleLogout]);

  useEffect(() => {
    if (token && user?.role === 'customer') {
      void loadCustomerData();
    }
  }, [token, user?.role, loadCustomerData]);

  useEffect(() => {
    if (token && user) {
      void loadTransfers();
    }
  }, [token, user, loadTransfers]);

  async function handleLoginSubmit(e: FormEvent) {
    e.preventDefault();
    setLoginLoading(true);
    setLoginError(null);
    try {
      const res = await login({
        email,
        password,
        captcha_id: captcha?.captcha_id,
        captcha_answer: captcha ? captchaAnswer : undefined,
      });
      sessionStorage.setItem(TOKEN_KEY, res.token);
      sessionStorage.setItem(USER_KEY, JSON.stringify(res.user));
      setToken(res.token);
      setUser(res.user);
      setCaptcha(null);
      setCaptchaAnswer('');
    } catch (err) {
      if (err instanceof ApiError) {
        setLoginError(err.message);
        if (err.captchaRequired && err.captcha) {
          setCaptcha(err.captcha);
          setCaptchaAnswer('');
        }
      } else {
        setLoginError('Unable to reach server.');
      }
    } finally {
      setLoginLoading(false);
    }
  }

  async function handleSendMoney(e: FormEvent) {
    e.preventDefault();
    if (!token || !beneficiaryId) return;
    setSendLoading(true);
    setSendError(null);
    setSendSuccess(null);

    try {
      const idempotencyKey = pendingIdempotencyKey ?? crypto.randomUUID();
      if (!pendingIdempotencyKey) {
        setPendingIdempotencyKey(idempotencyKey);
      }
      const created = await createTransfer(
        token,
        { beneficiary_user_id: Number(beneficiaryId), amount },
        idempotencyKey
      );
      setAmount('');
      setPendingIdempotencyKey(null);
      setSendSuccess(
        created.status === 'pending'
          ? `Transfer #${created.id} for PKR ${created.amount} is pending admin approval (funds held).`
          : `Transfer #${created.id} for PKR ${created.amount} completed.`
      );
      await Promise.all([loadCustomerData(), loadTransfers()]);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        handleLogout();
        return;
      }
      setSendError(err instanceof Error ? err.message : 'Transfer failed.');
    } finally {
      setSendLoading(false);
    }
  }

  async function handleCancel(transferId: number) {
    if (!token) return;
    setActionId(transferId);
    setTransfersError(null);
    try {
      await cancelTransfer(token, transferId);
      await Promise.all([loadCustomerData(), loadTransfers()]);
    } catch (err) {
      setTransfersError(err instanceof Error ? err.message : 'Failed to cancel transfer.');
    } finally {
      setActionId(null);
    }
  }

  async function handleApprove(transferId: number) {
    if (!token) return;
    setActionId(transferId);
    setTransfersError(null);
    try {
      await approveAdminTransfer(token, transferId);
      await loadTransfers();
    } catch (err) {
      setTransfersError(err instanceof Error ? err.message : 'Failed to approve transfer.');
    } finally {
      setActionId(null);
    }
  }

  if (!token || !user) {
    return (
      <main className="container">
        <h1>Digital Wallet Login</h1>
        <form onSubmit={handleLoginSubmit} className="card">
          <label>
            Email
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              required
            />
          </label>
          <label>
            Password
            <input
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              required
            />
          </label>

          {captcha && (
            <label>
              CAPTCHA: <strong>{captcha.question}</strong>
              <input
                type="text"
                value={captchaAnswer}
                onChange={(e) => setCaptchaAnswer(e.target.value)}
                placeholder="Enter answer"
                required
              />
            </label>
          )}

          {loginError && <p className="error">{loginError}</p>}

          <button type="submit" disabled={loginLoading}>
            {loginLoading ? 'Signing in...' : 'Sign In'}
          </button>
        </form>
      </main>
    );
  }

  return (
    <main className="container">
      <header className="header">
        <div>
          <h1>Digital Wallet</h1>
          <p className="muted">
            Signed in as <strong>{user.name}</strong> ({user.role})
          </p>
        </div>
        <button type="button" onClick={handleLogout} className="secondary">
          Logout
        </button>
      </header>

      {user.role === 'customer' && (
        <>
          <section className="card">
            <h2>My Wallet</h2>
            {walletLoading && <p>Loading wallet...</p>}
            {walletError && <p className="error">{walletError}</p>}
            {wallet && (
              <div className="balance-grid">
                <div>
                  <span className="muted">Available Balance</span>
                  <p className="balance">
                    {wallet.currency} {wallet.balance}
                  </p>
                </div>
                <div>
                  <span className="muted">Held Balance</span>
                  <p className="balance held">
                    {wallet.currency} {wallet.held_balance}
                  </p>
                </div>
              </div>
            )}
          </section>

          <section className="card">
            <h2>Send Money</h2>
            {wallet && wallet.beneficiaries.length === 0 ? (
              <p className="muted">No saved beneficiaries available.</p>
            ) : (
              <form onSubmit={handleSendMoney}>
                <label>
                  Beneficiary
                  <select
                    value={beneficiaryId}
                    onChange={(e) => {
                      setBeneficiaryId(e.target.value);
                      setPendingIdempotencyKey(null);
                    }}
                    required
                  >
                    {wallet?.beneficiaries.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.nickname || b.name} ({b.email})
                      </option>
                    ))}
                  </select>
                </label>
                <label>
                  Amount (PKR)
                  <input
                    type="number"
                    step="0.01"
                    min="1"
                    value={amount}
                    onChange={(e) => {
                      setAmount(e.target.value);
                      setPendingIdempotencyKey(null);
                    }}
                    placeholder="e.g. 5000"
                    required
                  />
                </label>
                {sendError && <p className="error">{sendError}</p>}
                {sendSuccess && <p className="success">{sendSuccess}</p>}
                <button type="submit" disabled={sendLoading}>
                  {sendLoading ? 'Sending...' : 'Send Money'}
                </button>
              </form>
            )}
          </section>
        </>
      )}

      <section className="card">
        <div className="row-between">
          <h2>{user.role === 'admin' ? 'Pending Transfers (Admin)' : 'My Transfers'}</h2>
          {user.role === 'customer' && (
            <select
              value={statusFilter}
              onChange={(e) => {
                setStatusFilter(e.target.value);
                setPage(1);
              }}
            >
              <option value="">All statuses</option>
              <option value="completed">Completed</option>
              <option value="pending">Pending</option>
              <option value="cancelled">Cancelled</option>
              <option value="expired">Expired</option>
            </select>
          )}
        </div>

        {transfersLoading && <p>Loading transfers...</p>}
        {transfersError && <p className="error">{transfersError}</p>}

        {!transfersLoading && transfers.length === 0 ? (
          <p className="muted">No transfers found.</p>
        ) : (
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>From</th>
                <th>To</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              {transfers.map((t) => (
                <tr key={t.id}>
                  <td>#{t.id}</td>
                  <td>{t.sender.name}</td>
                  <td>{t.receiver.name}</td>
                  <td>
                    {t.currency} {t.amount}
                  </td>
                  <td>
                    <span className={`badge ${t.status}`}>{t.status}</span>
                  </td>
                  <td>
                    {user.role === 'customer' &&
                      t.status === 'pending' &&
                      t.sender.id === user.id && (
                        <button
                          type="button"
                          className="danger"
                          disabled={actionId === t.id}
                          onClick={() => handleCancel(t.id)}
                        >
                          {actionId === t.id ? 'Cancelling...' : 'Cancel'}
                        </button>
                      )}
                    {user.role === 'admin' && t.status === 'pending' && (
                      <button
                        type="button"
                        disabled={actionId === t.id}
                        onClick={() => handleApprove(t.id)}
                      >
                        {actionId === t.id ? 'Approving...' : 'Approve'}
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}

        {lastPage > 1 && (
          <div className="pagination">
            <button
              type="button"
              className="secondary"
              disabled={page <= 1}
              onClick={() => setPage((p) => p - 1)}
            >
              Previous
            </button>
            <span>
              Page {page} of {lastPage}
            </span>
            <button
              type="button"
              className="secondary"
              disabled={page >= lastPage}
              onClick={() => setPage((p) => p + 1)}
            >
              Next
            </button>
          </div>
        )}
      </section>
    </main>
  );
}
