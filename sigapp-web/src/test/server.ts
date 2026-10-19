import { setupServer } from 'msw/node';
import { http, HttpResponse } from 'msw';

export const handlers = [
  http.get('*/auth/me', () => {
    return HttpResponse.json({
      user: {
        id: 1,
        name: 'Rima PIC',
        username: 'rima',
        role: 'pic',
      },
    });
  }),
  http.post('*/auth/logout', () => {
    return HttpResponse.json({ message: 'Logout berhasil' });
  }),
];

export const server = setupServer(...handlers);
