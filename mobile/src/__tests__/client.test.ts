import { api, ApiError, connection } from '@/api/client';

const answer = (status: number, body: unknown) =>
    Promise.resolve({
        ok: status < 400,
        status,
        json: () =>
            body === undefined
                ? Promise.reject(new Error('not JSON'))
                : Promise.resolve(body),
    } as Response);

const fetchMock = jest.fn();

beforeEach(() => {
    fetchMock.mockReset();
    globalThis.fetch = fetchMock;
    Object.assign(connection, {
        server: 'https://taskora.example.com',
        token: 'secret',
        company: 'nile',
        locale: 'ar',
        onSignedOut: jest.fn(),
    });
});

test('a request carries the token, the company and the language', async () => {
    fetchMock.mockReturnValue(answer(200, { data: 1 }));

    await expect(
        api('timer', { method: 'POST', body: { a: 1 } }),
    ).resolves.toEqual({
        data: 1,
    });

    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('https://taskora.example.com/api/v1/timer');
    expect(init.body).toBe('{"a":1}');
    expect(init.headers).toMatchObject({
        Authorization: 'Bearer secret',
        'X-Company': 'nile',
        'Accept-Language': 'ar',
    });
});

test('another server never gets the token', async () => {
    fetchMock.mockReturnValue(answer(200, { data: {} }));

    await api('app', { server: 'https://other.example.com' });

    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('https://other.example.com/api/v1/app');
    expect(init.headers).not.toHaveProperty('Authorization');
    expect(init.headers).not.toHaveProperty('X-Company');
});

test('what is wrong with a form', async () => {
    fetchMock.mockReturnValue(
        answer(422, { message: 'لا', errors: { title: ['مطلوب'] } }),
    );

    const error = await api('x').catch((e: ApiError) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).field('title')).toBe('مطلوب');
    expect((error as ApiError).field('other')).toBeUndefined();
});

test('a token the server refuses signs the phone out', async () => {
    fetchMock.mockReturnValue(answer(401, { message: 'Unauthenticated.' }));
    await expect(api('me')).rejects.toMatchObject({ status: 401 });
    expect(connection.onSignedOut).toHaveBeenCalledTimes(1);

    // A wrong password at sign-in is not a lost session.
    connection.token = null;
    await expect(api('auth/token')).rejects.toMatchObject({ status: 401 });
    expect(connection.onSignedOut).toHaveBeenCalledTimes(1);
});

test('no signal, and something that isn’t Taskora', async () => {
    fetchMock.mockReturnValue(Promise.reject(new TypeError('failed')));
    await expect(api('me')).rejects.toMatchObject({ status: 0 });

    fetchMock.mockReturnValue(answer(200, undefined));
    await expect(api('app')).rejects.toMatchObject({ status: 0 });
});
