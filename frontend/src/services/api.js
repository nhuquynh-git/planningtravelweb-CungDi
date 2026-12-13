const rawBaseUrl = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8001/api';
const API_BASE_URL = rawBaseUrl.replace(/\/+$/, '');

// Token storage key
const TOKEN_KEY = 'auth_token';

/**
 * Get stored token
 */
function getToken() {
    return localStorage.getItem(TOKEN_KEY);
}

/**
 * Make API request with authentication
 */
async function request(endpoint, options = {}) {
    const token = getToken();
    
    const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData;
    const headers = {
        Accept: "application/json",
        ...(isFormData ? {} : { "Content-Type": "application/json" }),
        ...options.headers,
    };

    // Add authorization header if token exists
    if (token) {
        headers['Authorization'] = `Bearer ${token}`;
    }

    const normalizedEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;

    let response;
    try {
        response = await fetch(`${API_BASE_URL}${normalizedEndpoint}`, {
            ...options,
            headers,
            // Include credentials for cookie-based auth
            credentials: 'include',
        });
    } catch {
        throw new Error('Không thể kết nối đến máy chủ backend tại ' + API_BASE_URL + ' (Failed to fetch). Vui lòng kiểm tra backend server.');
    }

    let data;
    const contentType = response.headers.get('content-type');
    if (contentType && contentType.includes('application/json')) {
        data = await response.json();
    } else {
        const text = await response.text();
        throw new Error(text || `Yêu cầu thất bại với mã trạng thái ${response.status}`);
    }

    if (!response.ok) {
        // Handle 401 Unauthorized
        if (response.status === 401) {
            localStorage.removeItem(TOKEN_KEY);
            localStorage.removeItem('auth_user');
        }
        const err = new Error(data.message || `Yêu cầu thất bại (${response.status}) tại ${normalizedEndpoint}`);
        err.status = response.status;
        err.errors = data.errors ?? null;
        err.code = data.errors?.code ?? null;
        throw err;
    }

    return data;
}

export const api = {
    get: (endpoint) => request(endpoint),

    blob: async (endpoint) => {
        const token = getToken();
        const normalizedEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
        const response = await fetch(`${API_BASE_URL}${normalizedEndpoint}`, {
            headers: token ? { Authorization: `Bearer ${token}` } : {},
            credentials: 'include',
        });

        if (!response.ok) {
            if (response.status === 401) {
                localStorage.removeItem(TOKEN_KEY);
                localStorage.removeItem('auth_user');
            }
            throw new Error(`Không thể tải ảnh (${response.status})`);
        }

        return response.blob();
    },

    post: (endpoint, body, options = {}) =>
        request(endpoint, {
            ...options,
            method: "POST",
            body: JSON.stringify(body),
        }),

    put: (endpoint, body) =>
        request(endpoint, {
            method: "PUT",
            body: JSON.stringify(body),
        }),

    upload: (endpoint, formData) =>
        request(endpoint, {
            method: "POST",
            body: formData,
        }),

    delete: (endpoint) =>
        request(endpoint, {
            method: "DELETE",
        }),
};
