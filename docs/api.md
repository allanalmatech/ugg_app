# API v1

The full contract is [openapi.json](openapi.json), written from the code by `php web/cli/openapi.php`. A test fails if it is out of date.

- **Base:** `https://your-server/api/v1`. JSON in and out, except document uploads (multipart, field `files[]`).
- **Answer:** `{"ok": true, "request_id", "server_time", "data"}` or `{"ok": false, ..., "error": {"code", "message", "fields"}}`.
- **Sign-in:** `POST /auth/login` gives an access token (15 minutes) and a refresh token. Send `Authorization: Bearer ...`. Each refresh gives a new pair; using an old refresh token ends the sign-in.
- **Money** is text with two decimals. **Dates** are `YYYY-MM-DD`; times are UTC.
- **Lists** take `page`, `page_size` (at most 100), `q`, `status`, `sort` (`-column` for descending).
- **Changing:** send the `row_version` you read. A 409 `CONFLICT` means someone else changed the record; read it again and show both versions.
- **Retrying:** send the same `idempotency_key` (8 to 80 characters) with every attempt at a create or upload. It is saved once.
- **Approval steps:** `POST /{resource}/{id}/decisions` with `action`, `row_version` and `reason`.
- **Building screens:** `GET /definitions` describes the records this person may open, `GET /forms/{type}` the fields and choices for entering one.
