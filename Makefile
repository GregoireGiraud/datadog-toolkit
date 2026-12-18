check:
	docker compose build
	docker compose run --rm php highest
	docker compose run --rm php lowest
