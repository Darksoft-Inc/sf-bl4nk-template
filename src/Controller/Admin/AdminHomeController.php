<?php

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The landing page of the admin area. Each role reaches its own section
 * from the navigation, so ROLE_ADMIN alone still opens a page.
 */
#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
final class AdminHomeController extends AbstractController
{
    #[Route('', name: 'app_admin_index')]
    public function index(): Response
    {
        return $this->render('admin/index.html.twig');
    }
}
