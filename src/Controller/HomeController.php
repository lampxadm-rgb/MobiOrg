<?php

namespace App\Controller;

use App\Core\Controller;
use App\Model\User;

class HomeController extends Controller
{
    public function index()
    {
        if (isset($_SESSION['user_id'])) {
            // Utente autenticato: Dashboard
            $userService = new \App\Service\UserService();
            $user = $userService->find((int)$_SESSION['user_id']);
            
            $data = [
                "pageTitle" => trans('dashboard.title'),
                "user" => $user
            ];
            
            $this->render('home/dashboard', $data);
        } else {
            // Utente non autenticato: Public Home
            $data = [
                "pageTitle" => trans('home_public.title')
            ];
            
            $this->render('home/public', $data);
        }
    }
}
