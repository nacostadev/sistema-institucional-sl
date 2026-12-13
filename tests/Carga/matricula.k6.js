// R-09 (A.8.6): prueba de carga controlada con k6 (Grafana k6, open source).
//
// Simula usuarios que entran al portal durante la matrícula. Solo usa páginas públicas
// (/up y /login): el inicio de sesión real exige el código OTP enviado por correo y no se automatiza.
//
// Ejecutar desde una máquina distinta del VPS (para no medir la carga del propio generador):
//   k6 run -e BASE_URL=http://IP_DEL_VPS:8000 tests/Carga/matricula.k6.js
// Mientras corre, en el VPS ejecutar scripts/monitoreo_recursos.sh cada minuto (o el cron cada 5 min).
//
// Nota: el límite de intentos del login (RateLimiter) solo actúa en POST /login, por eso
// esta prueba usa GET y no se confunde con un bloqueo por abuso.

import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

export const options = {
    // Carga controlada y escalonada: subir, mantener y bajar.
    stages: [
        { duration: '1m', target: 10 },
        { duration: '3m', target: 30 },
        { duration: '1m', target: 50 },
        { duration: '1m', target: 0 },
    ],
    thresholds: {
        http_req_failed: ['rate<0.01'],      // menos de 1 % de errores
        http_req_duration: ['p(95)<2000'],   // 95 % de respuestas en menos de 2 s
    },
};

export default function () {
    const salud = http.get(`${BASE_URL}/up`);
    check(salud, { 'aplicación en línea (200)': (r) => r.status === 200 });

    const login = http.get(`${BASE_URL}/login`);
    check(login, {
        'login responde 200': (r) => r.status === 200,
        'formulario de acceso visible': (r) => r.body.includes('Inicia sesión'),
    });

    sleep(1);
}
