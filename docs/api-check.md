# API check against PostgreSQL

Run on 2026-12-12 on macOS, PostgreSQL 18 in Docker, starting from an empty database. Every answer below is the real output, and each one matched the expected answer (✓).

## Start

```sh
docker compose down -v
docker compose up -d
php artisan serve --port=5080
```

`docker compose down -v` deletes the database volume, so only the rooms R7 and R8 exist afterwards. Run the requests from the project folder in a second terminal.

## 1. Search 12–14 November: R7 and R8 are free ✓

```sh
curl -s -w "\n%{http_code}\n" "http://127.0.0.1:5080/rooms/availability?checkIn=2026-11-12&checkOut=2026-11-14"
```

```text
{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R7","type":"Standard"},{"number":"R8","type":"Deluxe"}],"next":null}
200
```

## 2. Maya books R7 for 12–14 November ✓

```sh
curl -s -w "\n%{http_code}\n" -X POST -H "Content-Type: application/json" --data "@docs/requests/maya-r7.json" http://127.0.0.1:5080/reservations
```

```text
{"id":"R101","status":"Confirmed","notificationFailed":false}
201
```

## 3. Omar asks for R7 for 13–15 November: the night of the 13th is taken ✓

```sh
curl -s -w "\n%{http_code}\n" -X POST -H "Content-Type: application/json" --data "@docs/requests/omar-r7.json" http://127.0.0.1:5080/reservations
```

```text
{"title":"Unavailable","status":409,"detail":"The room is booked for at least one night of this stay."}
409
```

## 4. Omar asks for R8 for 15–15 November: no night at all ✓

```sh
curl -s -w "\n%{http_code}\n" -X POST -H "Content-Type: application/json" --data "@docs/requests/omar-r8.json" http://127.0.0.1:5080/reservations
```

```text
{"title":"InvalidDates","status":400,"detail":"checkOut must be after checkIn."}
400
```

## 5. Search again: only R8 is free ✓

The same command as request 1.

```text
{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R8","type":"Deluxe"}],"next":null}
200
```

## 6. Cancel R101 ✓

```sh
curl -s -w "\n%{http_code}\n" -X DELETE http://127.0.0.1:5080/reservations/R101
```

```text

204
```

## 7. Cancel R101 a second time ✓

The same command as request 6.

```text
{"title":"NotFound","status":404,"detail":"There is no confirmed reservation R101."}
404
```

## Restart check: the booking survives

Maya books again with the command of request 2:

```text
{"id":"R102","status":"Confirmed","notificationFailed":false}
201
```

The app was then stopped (Ctrl+C) and started again. The search of request 1 still shows that R7 is booked:

```text
{"checkIn":"2026-11-12","checkOut":"2026-11-14","rooms":[{"number":"R8","type":"Deluxe"}],"next":null}
200
```

The table after the check:

```sh
docker compose exec db psql -U hotel -d hotel -c "SELECT id, guest_name, room, check_in, check_out, status FROM reservations ORDER BY id;"
```

```text
  id  | guest_name | room |  check_in  | check_out  |  status
------+------------+------+------------+------------+-----------
 R101 | Maya       | R7   | 2026-11-12 | 2026-11-14 | Cancelled
 R102 | Maya       | R7   | 2026-11-12 | 2026-11-14 | Confirmed
(2 rows)
```
