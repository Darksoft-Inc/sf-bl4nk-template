<?php

namespace App\Controller\Admin;

use App\Repository\ActionRunRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\Pagination\PaginatorInterface;

#[Route('/admin/action-runs')]
#[IsGranted('ROLE_SUPERVISOR')]
final class AdminActionRunController extends AbstractController
{
    #[Route('', name: 'app_admin_action_run_index')]
    public function index(ActionRunRepository $runs, PaginatorInterface $paginator): Response
    {
        $pagination = $paginator->query($runs->listQueryBuilder())->perPage(10)->paginate();

        return $this->render('admin/action_run/index.html.twig', [
            'pagination' => $pagination,
        ]);
    }
}
