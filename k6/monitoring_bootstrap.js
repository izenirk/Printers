/**
 * Нагрузка на JSON bootstrap «Мониторинг» (как сценарий FUNC-POS-LOAD-01).
 *
 * Без авторизации Laravel отдаёт JSON страницы входа (всё равно грузит приложение).
 * С кукой сессии — полноценный ответ мониторинга.
 *
 * Переменные окружения:
 *   BASE_URL          — корень приложения (обязательно совпадает с APP_URL)
 *   K6_COOKIE         — опционально: строка Cookie, например laravel_session=...; XSRF-TOKEN=...
 *   K6_LOGIN          — опционально: логин LDAP (вместе с K6_PASSWORD включает вход в начале VU)
 *   K6_PASSWORD       — пароль для K6_LOGIN
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const baseUrl = (__ENV.BASE_URL || 'http://10.100.3.197:8000').replace(/\/$/, '');

function extractCsrf(html) {
  const m = String(html).match(/name="csrf-token"\s+content="([^"]+)"/);
  return m ? m[1] : '';
}

/** У каждого VU свой cookie jar; логин LDAP выполняется один раз. */
let jar = null;
let loginState = 'none'; // none | ok | failed

function ensureSession() {
  if (__ENV.K6_COOKIE) {
    return { headers: { Cookie: __ENV.K6_COOKIE } };
  }

  if (!__ENV.K6_LOGIN || !__ENV.K6_PASSWORD) {
    return { headers: {} };
  }

  if (loginState === 'ok') {
    return { jar };
  }
  if (loginState === 'failed') {
    return { headers: {} };
  }

  jar = new http.CookieJar();

  const get = http.get(`${baseUrl}/`, { jar, tags: { name: 'login_get' } });
  if (get.status !== 200) {
    loginState = 'failed';
    return { headers: {} };
  }

  const csrf = extractCsrf(get.body);
  const post = http.post(
    `${baseUrl}/`,
    JSON.stringify({
      login: __ENV.K6_LOGIN,
      password: __ENV.K6_PASSWORD,
    }),
    {
      jar,
      tags: { name: 'login_post' },
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf,
      },
    }
  );

  check(post, { 'login 200': (r) => r.status === 200 });
  if (post.status === 200) {
    loginState = 'ok';
    return { jar };
  }
  loginState = 'failed';
  return { headers: {} };
}

export const options = {
  scenarios: {
    monitoring_bootstrap: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '20s', target: 5 },
        { duration: '1m', target: 20 },
        { duration: '20s', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.05'],
    'http_req_duration{name:monitoring_bootstrap}': ['p(95)<8000'],
  },
};

export default function () {
  const session = ensureSession();
  const params = {
    tags: { name: 'monitoring_bootstrap' },
    ...session,
  };

  const url = `${baseUrl}/api/spa/bootstrap?path=${encodeURIComponent('/monitoring')}`;
  const res = http.get(url, params);

  check(res, {
    'bootstrap 200': (r) => r.status === 200,
    'bootstrap json': (r) => {
      try {
        const j = r.json();
        return j && (j.component !== undefined || j.redirect !== undefined);
      } catch {
        return false;
      }
    },
  });

  sleep(1);
}
