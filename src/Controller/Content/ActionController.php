<?php

namespace App\Controller\Content;

use App\Action\Action;
use App\Action\ActionDefinition;
use App\Action\ActionPresentation;
use App\Action\ActionRegistry;
use App\Action\ActionRunner;
use App\Entity\User;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The action surfaces: the discovery page, the fragment endpoint that
 * re-renders the popup while the user fills the form, and the run
 * endpoint. Execution is synchronous, so the run answers in the same
 * request with a flash and a redirect back.
 */
#[Route('/actions')]
#[IsGranted('ROLE_USER')]
final class ActionController extends AbstractController
{
    public function __construct(
        private readonly ActionRegistry $registry,
        private readonly ActionPresentation $presentation,
        private readonly ActionRunner $runner,
        private readonly TranslatorInterface $translator,
        private readonly ManagerRegistry $doctrine,
    ) {
    }

    #[Route('', name: 'app_action_index')]
    public function index(): Response
    {
        return $this->render('content/action/index.html.twig', [
            'entries' => $this->presentation->entriesFor($this->user(), null, null),
        ]);
    }

    /**
     * Re-renders the popup fragment with the values the user typed so
     * far: the form, the preview, the cost, and the refusal reason track
     * the input. The response replaces the fragment the Stimulus
     * controller watches.
     */
    #[Route('/preview/{slug}', name: 'app_action_preview', requirements: ['slug' => Action::SLUG_REQUIREMENT], methods: ['POST'])]
    public function preview(string $slug, Request $request): Response
    {
        $definition = $this->definition($slug);
        $this->denyAccessUnlessGranted($definition->role);

        $user = $this->user();
        $subject = $this->subject($definition, $request);

        $entry = $this->presentation->entryFor($definition, $user, $subject, $request->request->all());

        return $this->render('content/action/_form.html.twig', [
            'entry' => $entry,
            'returnTo' => $this->returnTo($request),
        ]);
    }

    /**
     * Runs the action: the runner executes synchronously, records the
     * run, charges the cost, and returns what happened, and the flash
     * answers it.
     */
    #[Route('/run/{slug}', name: 'app_action_run', requirements: ['slug' => Action::SLUG_REQUIREMENT], methods: ['POST'])]
    public function run(string $slug, Request $request): Response
    {
        $definition = $this->definition($slug);
        $this->denyAccessUnlessGranted($definition->role);

        $user = $this->user();
        $subject = $this->subject($definition, $request);

        $input = new $definition->input();
        $form = $this->createForm($definition->form, $input, ['csrf_token_id' => 'action-'.$slug]);
        $form->handleRequest($request);

        if (!$form->isValid()) {
            $this->addFlash('warning', $this->translator->trans('actions.form_invalid', domain: 'actions'));

            return $this->redirect($this->returnTo($request));
        }

        $outcome = $this->runner->run($slug, $user, $subject, $input);

        if (null !== $outcome->refusal) {
            $this->addFlash('warning', $this->translator->trans($outcome->refusal->reason, $outcome->refusal->parameters, 'actions'));
        } elseif ($outcome->succeeded) {
            $this->addFlash('success', $this->translator->trans($slug.'.flash.success', ['%result%' => $outcome->run?->getResult()], 'actions'));
        } else {
            $this->addFlash('danger', $this->translator->trans('actions.flash.failure', ['%result%' => $outcome->run?->getResult()], 'actions'));
        }

        return $this->redirect($this->returnTo($request));
    }

    private function definition(string $slug): ActionDefinition
    {
        $definition = $this->registry->get($slug);

        if (null === $definition) {
            throw $this->createNotFoundException(\sprintf('The action "%s" does not exist.', $slug));
        }

        return $definition;
    }

    private function user(): User
    {
        $user = $this->getUser();
        \assert($user instanceof User);

        return $user;
    }

    /**
     * The subject row the query names. Attached actions carry it in the
     * query; global actions take none.
     */
    private function subject(ActionDefinition $definition, Request $request): ?object
    {
        if (null === $definition->subject) {
            return null;
        }

        $id = $request->query->getInt('subject');

        if ($id < 1) {
            throw $this->createNotFoundException('The action needs a subject, and the query names none.');
        }

        /** @var object|null $subject */
        $subject = $this->doctrine->getManager()->find($definition->subject, $id);

        if (null === $subject) {
            throw $this->createNotFoundException(\sprintf('The subject "%s" with id %d does not exist.', $definition->subject, $id));
        }

        return $subject;
    }

    /**
     * Where the run answers. The return parameter names a local path of
     * the page the popup opened from; anything else falls back to the
     * action page, so an outside value cannot redirect the response.
     */
    private function returnTo(Request $request): string
    {
        $return = $request->query->get('return');

        if (\is_string($return) && str_starts_with($return, '/') && !str_starts_with($return, '//')) {
            return $return;
        }

        return $this->generateUrl('app_action_index');
    }
}
