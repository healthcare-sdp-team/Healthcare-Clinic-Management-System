# M11.4D Administrator and Shared UI A-02

Removed the leading CRLF before the opening PHP tag in the shared statistic-card definition. Buffered import now emits zero bytes, with no BOM or warning suppression. The shared card still renders in all four roles.

The delivered mock Administrator HTTP response passed 200, PDF content type, attachment filename header, exact content length, signature at offset zero, complete EOF, cross-reference and object offsets, and decompressed stream content for the expected report title, appointment and Confirmed status. Invalid report input returned 422. Signed-out access redirected, and an authenticated Receptionist received 403. The Receptionist PDF also passed response type, length, signature and EOF checks. The browser manual checklist includes opening the exported document in its PDF viewer.
