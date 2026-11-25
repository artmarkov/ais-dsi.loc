# dev.ps1 — карманная памятка по school-docker
# powershell .\dev.ps1 help - запуск
param([string]$Action = "help", [string]$Service = "php")

$ErrorActionPreference = "Stop"

function Show-Help {
    Write-Host ""
    Write-Host "  dev.ps1 — школьный проект (Yii2 + Docker)" -ForegroundColor Cyan
    Write-Host ""
    Write-Host "  up        Поднять все контейнеры"
    Write-Host "  down      Остановить и удалить контейнеры (данные БД остаются)"
    Write-Host "  stop      Просто остановить"
    Write-Host "  status    Список контейнеров со статусами"
    Write-Host "  logs      Логи сервиса (пример: .\dev.ps1 logs web)"
    Write-Host "  migrate   Накатить миграции + сбросить кэш"
    Write-Host "  fresh     ПЕРЕСОЗДАТЬ БД из миграций (удалит данные!)"
    Write-Host "  composer  composer install + миграции + кэш"
    Write-Host "  reload    Перезагрузить Apache (после правки *.conf)"
    Write-Host "  check     Проверить конфиг Apache (httpd -t)"
    Write-Host "  enter     Войти в php-контейнер (sh)"
    Write-Host ""
}

switch ($Action) {
    "help"    { Show-Help }

    "up"      { docker compose up -d; docker compose ps }

    "down"    { docker compose down }

    "stop"    { docker compose stop }

    "status"  { docker compose ps -a }

    "logs"    { docker compose logs $Service --tail 50 }

    "migrate" {
        docker compose exec php sh -c "php yii migrate --interactive=0 && php yii cache/flush-all"
    }

    "fresh" {
        Write-Host "ВНИМАНИЕ: база данных будет пересоздана. Данные удалятся." -ForegroundColor Yellow
        $answer = Read-Host "Продолжить? (y/n)"
        if ($answer -eq "y") {
            docker compose exec php sh -c "php yii migrate/fresh --interactive=0 && php yii cache/flush-all"
        } else {
            Write-Host "Отменено."
        }
    }

    "composer" {
        docker compose exec php sh -c "composer install --no-interaction && php yii migrate --interactive=0 && php yii cache/flush-all"
    }

    "reload" {
        docker compose exec web httpd -t
        if ($LASTEXITCODE -eq 0) {
            docker compose exec web httpd -k restart
            Write-Host "Apache перезагружен." -ForegroundColor Green
        }
    }

    "check" {
        docker compose exec web httpd -t
    }

    "enter"   { docker compose exec php sh }

    default   { Show-Help }
}