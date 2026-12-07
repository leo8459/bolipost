<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;

class ReportMailRecipients
{
    public const NATIONAL = 'NACIONAL';

    public function all(string $setting): array
    {
        $recipients = json_decode((string) AppSetting::getValue($setting, '{}'), true);

        return is_array($recipients) ? $recipients : [];
    }

    public function add(string $setting, string $scope, string $email, string $name): bool
    {
        return Cache::store('database')->lock($setting, 15)->block(5, function () use ($setting, $scope, $email, $name): bool {
            $recipients = $this->all($setting);
            if (isset($recipients[$scope][$email])) {
                return false;
            }

            $recipients[$scope][$email] = $name;
            AppSetting::setValue($setting, json_encode($recipients, JSON_THROW_ON_ERROR));

            return true;
        });
    }

    public function remove(string $setting, string $scope, string $email): bool
    {
        return Cache::store('database')->lock($setting, 15)->block(5, function () use ($setting, $scope, $email): bool {
            $recipients = $this->all($setting);
            if (! isset($recipients[$scope][$email])) {
                return false;
            }

            unset($recipients[$scope][$email]);
            AppSetting::setValue($setting, json_encode($recipients, JSON_THROW_ON_ERROR));

            return true;
        });
    }
}
