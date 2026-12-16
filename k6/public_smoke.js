/**
 * Лёгкий смоук: health-check и главная страница без авторизации.
 * Запуск: BASE_URL=http://10.100.3.197:8000 npm run k6:smoke
 */
import http from 'k6/http';
import { check, sleep } from 'k6';

const baseUrl = (__ENV.BASE_URL || 'http://10.100.3.197:8000').replace(/\/$/, '');

export const options = {
  vus: 5,
  duration: '30s',
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<3000'],
  },
};

export default function () {
  const up = http.get(`${baseUrl}/up`, { tags: { name: 'health_up' } });
  check(up, { 'GET /up 200': (r) => r.status === 200 });

  const home = http.get(`${baseUrl}/`, { tags: { name: 'spa_shell' } });
  check(home, { 'GET / 200': (r) => r.status === 200 });

  sleep(0.3);
}
