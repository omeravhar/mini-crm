# Protected Engine POC

Compile the Go engine:

```bash
go build -o protected-engine protected-engine/main.go
```

Place the compiled binary at:

```bash
storage/app/bin/protected-engine
```

Grant execute permissions:

```bash
chmod +x storage/app/bin/protected-engine
```

Environment variables:

```dotenv
PROTECTED_ENGINE_BINARY=/full/path/to/storage/app/bin/protected-engine
PROTECTED_ENGINE_TIMEOUT=10
```

Test the Laravel route with `curl`:

```bash
curl -X POST http://localhost/test-protected-engine \
  -H "Content-Type: application/json" \
  -d '{
    "action": "calculate_order_price",
    "payload": {
      "customer_type": "gold",
      "items": [
        { "sku": "A100", "qty": 2, "unit_price": 50 },
        { "sku": "B200", "qty": 1, "unit_price": 120 }
      ]
    }
  }'
```

Lead-related actions available in this POC:

- `lead_mutation_rules`
- `lead_follow_up_plan`
- `lead_filter_plan`
