<!DOCTYPE html>
<html lang="<?= $_SESSION['lang'] ?? 'en' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= trans('system.offline_title') ?> - DSC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            margin: 0; 
            padding: 0; 
            height: 100vh; 
            background-color: rgba(0,0,0,0.8); 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        .dsc-offline-container {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .dsc-offline-overlay {
            background-color: #fff;
            padding: 2.5rem;
            border-radius: 12px;
            text-align: center;
            max-width: 500px;
            width: 90%;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }
        .offline-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="dsc-offline-container">
        <div class="dsc-offline-overlay">
            <div class="offline-icon">⚠️</div>
            <h2 class="mb-3"><?= trans('system.offline_title') ?></h2>
            <p class="text-muted"><?= trans('system.offline_message') ?></p>
            <p class="mb-4"><?= trans('system.offline_details') ?></p>
            <p class="small text-secondary"><?= trans('system.retry_later') ?></p>
            
            <div class="d-grid gap-2 mt-4">
                <a href="" class="btn btn-primary" onclick="location.reload(); return false;"><?= trans('general.refresh') ?></a>
                <a href="/logout" class="btn btn-outline-danger"><?= trans('general.logout') ?></a>
            </div>
        </div>
    </div>
</body>
</html>
