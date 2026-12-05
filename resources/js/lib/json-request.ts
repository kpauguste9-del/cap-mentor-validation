export class RequestError extends Error {
    constructor(
        message: string,
        public status: number,
    ) {
        super(message);
    }
}

/** Requête JSON same-origin avec le jeton CSRF de Laravel. */
export async function jsonRequest<T>(
    url: string,
    method: string,
    data?: object,
): Promise<T> {
    const token = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));
    const result = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
        },
        body: data ? JSON.stringify(data) : undefined,
    });

    if (result.status === 204) {
        return undefined as T;
    }

    const payload = await result.json().catch(() => ({}));
    if (!result.ok) {
        throw new RequestError(
            payload.message ||
                'Le service n’a pas pu répondre. Votre texte est conservé, réessayez.',
            result.status,
        );
    }

    return payload as T;
}
